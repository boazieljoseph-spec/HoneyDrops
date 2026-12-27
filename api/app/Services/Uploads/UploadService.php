<?php

namespace App\Services\Uploads;

use App\Exceptions\ParseException;
use App\Models\AdminUser;
use App\Services\Ai\TextFixer;
use App\Models\EditorsMessageTranslation;
use App\Models\Language;
use App\Models\Upload;
use App\Services\Admin\DevotionAdminService;
use App\Services\Admin\LegacyMirror;
use App\Services\Content\ContentCache;
use App\Services\Parsing\JsonContentParser;
use App\Services\Parsing\PdfMagazineParser;
use App\Services\Parsing\PdfTextExtractor;
use App\Support\DateInput;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Upload -> extract (preview) -> import. The extracted payload is stored with
 * the upload, so preview, import and re-import are separate, repeatable steps.
 */
class UploadService
{
    public function __construct(
        private PdfTextExtractor $pdfText,
        private PdfMagazineParser $pdfParser,
        private JsonContentParser $jsonParser,
        private DevotionAdminService $devotions,
        private LegacyMirror $mirror,
        private ContentCache $cache,
        private TextFixer $textFixer,
    ) {
    }

    /**
     * @param  array{kind?: ?string, language?: ?string, month?: ?int, year?: ?int}  $options
     */
    public function handle(UploadedFile $file, array $options = []): Upload
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(1200);
        }

        @ini_set('max_execution_time', '1200');

        $kind = $options['kind'] ?? 'devotions';
        $extension = strtolower((string) $file->getClientOriginalExtension());

        if (! in_array($extension, ['pdf', 'json'], true)) {
            throw ValidationException::withMessages(['file' => ['Only PDF and JSON files are supported.']]);
        }

        $disk = (string) config('honey.uploads.disk', 'local');
        $context = $this->contextFromFile($file->getClientOriginalName(), $options);
        $uuid = (string) Str::uuid();
        $path = "uploads/{$kind}/{$uuid}.{$extension}";
        $stored = $file->storeAs("uploads/{$kind}", "{$uuid}.{$extension}", ['disk' => $disk]);

        if ($stored === false) {
            throw new RuntimeException('The file could not be stored.');
        }

        $bytes = Storage::disk($disk)->get($path);

        $upload = Upload::create([
            'uuid' => $uuid,
            'kind' => $kind,
            'disk' => $disk,
            'path' => $path,
            'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
            'mime' => $extension === 'pdf' ? 'application/pdf' : 'application/json',
            'size' => strlen($bytes),
            'sha256' => hash('sha256', $bytes),
            'language_code' => $context['language'],
            'month' => $context['month'],
            'year' => $context['year'],
            'status' => 'extracted',
            'warnings' => [],
        ]);

        try {
            if ($extension === 'pdf') {
                $language = $context['language'] ?? 'en';
                $text = $this->pdfText->extract(Storage::disk($disk)->path($path));
                $aiFixed = false;
                $aiWarnings = [];
                $aiLanguages = (array) config('honey.ai.languages', []);

                // Only fix text that is in the right script. Garbage text stays
                // as is and gets the clear "not readable" warning from the parser.
                if ($this->textFixer->enabled()
                    && in_array($language, $aiLanguages, true)
                    && $this->pdfParser->scriptRatio($text, $language) >= 0.2) {
                    $fix = $this->textFixer->fix($text, $language);
                    $text = $fix['text'];
                    $aiFixed = (bool) ($fix['applied'] ?? false);
                    $aiWarnings = $fix['warnings'] ?? [];
                }

                $parsed = $this->pdfParser->parse($text, [
                    'language' => $language,
                    'month' => $context['month'],
                    'year' => $context['year'],
                    'ai_fixed' => $aiFixed,
                ]);

                $payload = [
                    'language' => $language,
                    'month' => $context['month'],
                    'year' => $context['year'],
                    'devotions' => $parsed['devotions'],
                    'editors_message' => $parsed['editors_message'],
                    'warnings' => array_merge($aiWarnings, $parsed['warnings']),
                    'ai_fixed' => $aiFixed,
                ];

                $archived = $this->storeArchiveCopy($disk, $path, $language, $context['month'], $context['year']);

                if ($archived !== null) {
                    $payload['archived_as'] = $archived;
                }
            } else {
                $payload = $this->jsonParser->parse($bytes, $context);
            }

            $payload['warnings'] = array_values(array_merge($payload['warnings'] ?? [], $this->extraWarnings($payload, $kind, $extension)));
            $language = is_string($payload['language'] ?? null) ? strtolower($payload['language']) : null;

            if ($language !== null && ! in_array($language, Language::pluck('code')->all(), true)) {
                $payload['warnings'][] = "Language code \"{$language}\" is not in the languages table yet.";
                $language = null;
            }

            $upload->update([
                'status' => 'extracted',
                'extracted' => $payload,
                'warnings' => $payload['warnings'],
                'language_code' => $language ?? $upload->language_code,
                'month' => $payload['month'] ?? $upload->month,
                'year' => $payload['year'] ?? $upload->year,
            ]);
        } catch (ParseException $e) {
            $upload->update(['status' => 'failed', 'error' => $e->getMessage(), 'warnings' => []]);
        }

        return $upload->fresh();
    }

    /**
     * @param  array<int, string>|null  $dates  Optional subset of dates to import (devotions only).
     * @return array<string, mixed>
     */
    public function import(Upload $upload, ?array $dates, AdminUser $user): array
    {
        if ($upload->status === 'failed' || ! is_array($upload->extracted)) {
            throw ValidationException::withMessages(['upload' => ['This upload has no extracted content to import. Upload the file again.']]);
        }

        $payload = $upload->extracted;
        $knownLanguages = Language::pluck('code')->all();

        if ($upload->kind === 'devotions') {
            $items = is_array($payload['devotions'] ?? null) ? $payload['devotions'] : [];

            if (is_array($dates) && $dates !== []) {
                $items = array_values(array_filter($items, fn ($item) => in_array($item['date'] ?? null, $dates, true)));
            }

            if ($items === []) {
                throw ValidationException::withMessages(['upload' => ['There are no devotions to import from this upload.']]);
            }

            $created = 0;
            $updated = 0;
            $skipped = 0;
            $importedDates = [];
            $warnings = [];

            foreach ($items as $item) {
                $date = (string) ($item['date'] ?? '');
                $language = (string) ($item['language'] ?? '');

                if (! DateInput::isValidDate($date) || ! in_array($language, $knownLanguages, true)) {
                    $skipped++;
                    $warnings[] = "Skipped an item on {$date}: the date or language is not valid.";

                    continue;
                }

                $fields = $this->devotions->normalize($item);

                if ($fields['title'] === '' || $fields['blocks'] === []) {
                    $skipped++;
                    $warnings[] = "Skipped {$date} ({$language}): the title or body text is missing.";

                    continue;
                }

                $existed = $this->devotions->exists($date, $language);
                $this->devotions->write($date, $language, $fields, 'import');
                $existed ? $updated++ : $created++;
                $importedDates[] = $date;
            }

            if ($importedDates === []) {
                throw ValidationException::withMessages(['upload' => ['No devotions in this upload could be imported.', 'warnings' => $warnings]]);
            }

            sort($importedDates);

            $summary = [
                'devotions' => count($importedDates),
                'created' => $created,
                'updated' => $updated,
                'skipped' => $skipped,
                'dates' => $importedDates,
                'warnings' => $warnings,
            ];
        } else {
            $message = is_array($payload['editors_message'] ?? null) ? $payload['editors_message'] : null;

            if ($message === null) {
                throw ValidationException::withMessages(['upload' => ["This upload has no editor's message to import."]]);
            }

            $monthYear = is_string($message['month_year'] ?? null) ? DateInput::normalizeMonthYear($message['month_year']) : null;
            $language = (string) ($message['language'] ?? '');
            $content = trim((string) ($message['content'] ?? ''));

            if ($monthYear === null || ! in_array($language, $knownLanguages, true) || $content === '') {
                throw ValidationException::withMessages(['upload' => ["The editor's message needs month_year, a valid language and content."]]);
            }

            $existed = EditorsMessageTranslation::where(['month_year' => $monthYear, 'language_code' => $language])->exists();

            DB::transaction(function () use ($monthYear, $language, $message, $content) {
                $row = EditorsMessageTranslation::firstOrNew(['month_year' => $monthYear, 'language_code' => $language]);
                $row->fill([
                    'title' => trim((string) ($message['title'] ?? '')) ?: null,
                    'quote' => trim((string) ($message['quote'] ?? '')) ?: null,
                    'quote_reference' => trim((string) ($message['quote_reference'] ?? '')) ?: null,
                    'content' => $content,
                    'source' => 'import',
                ])->save();

                if ($language === 'en') {
                    $this->mirror->syncEnglishEditorsMessage($monthYear, $content);
                }
            });

            $this->cache->bump();

            $summary = [
                'editors_message' => ['month_year' => $monthYear, 'language' => $language, 'created' => ! $existed],
                'warnings' => [],
            ];
        }

        $upload->update(['status' => 'imported', 'imported_at' => now(), 'imported_by' => $user->id]);

        return $summary;
    }

    /**
     * @param  array{language?: ?string, month?: ?int, year?: ?int}  $options
     * @return array{language: ?string, month: ?int, year: ?int}
     */
    private function contextFromFile(string $originalName, array $options): array
    {
        $language = isset($options['language']) && $options['language'] !== '' && $options['language'] !== null
            ? strtolower(trim((string) $options['language']))
            : null;
        $month = DateInput::monthNumber($options['month'] ?? null);
        $year = isset($options['year']) && $options['year'] !== '' && $options['year'] !== null ? (int) $options['year'] : null;

        // File name hint: EN-DEC-2026.pdf
        if (preg_match('/\b([A-Za-z]{2,5})[_\-\s]([A-Za-z]{3,9})[_\-\s](\d{4})\b/', pathinfo($originalName, PATHINFO_FILENAME), $m)) {
            $languageMap = (array) config('honey.filename_languages', []);
            $key = strtoupper($m[1]);

            if ($language === null && isset($languageMap[$key])) {
                $language = $languageMap[$key];
            }

            if ($month === null) {
                $month = DateInput::monthNumber($m[2]);
            }

            if ($year === null) {
                $year = (int) $m[3];
            }
        }

        return ['language' => $language, 'month' => $month, 'year' => $year];
    }

    /**
     * Copies an uploaded PDF into the Downloads archive for its language:
     * archival/{LANG}/{YEAR}/{LANG}-{MON}-{YEAR}.pdf.
     * Returns the archive path relative to the archive disk.
     */
    private function storeArchiveCopy(string $disk, string $path, string $language, ?int $month, ?int $year): ?string
    {
        if ($month === null || $year === null || $month < 1 || $month > 12) {
            return null;
        }

        if (! in_array($language, Language::pluck('code')->all(), true)) {
            return null;
        }

        $bytes = Storage::disk($disk)->get($path);

        if ($bytes === null || $bytes === '') {
            return null;
        }

        $code = strtoupper($language);
        $monthAbbr = strtoupper(DateInput::monthAbbr($month));
        $prefix = trim((string) config('honey.uploads.archive_prefix', 'archival'), '/');
        $relative = "{$code}/{$year}/{$code}-{$monthAbbr}-{$year}.pdf";

        Storage::disk((string) config('honey.uploads.archive_disk', 'local'))->put("{$prefix}/{$relative}", $bytes);

        return $relative;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, string>
     */
    private function extraWarnings(array $payload, string $kind, string $extension): array
    {
        $warnings = [];

        if ($kind === 'devotions' && empty($payload['devotions'])) {
            $warnings[] = $extension === 'pdf'
                ? 'No devotions were found in this PDF.'
                : 'No devotions were found in this file.';
        }

        if ($kind === 'editors_message' && empty($payload['editors_message'])) {
            $warnings[] = "No editor's message was found in this file.";
        }

        return $warnings;
    }
}
