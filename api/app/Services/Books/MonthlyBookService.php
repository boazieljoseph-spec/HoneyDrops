<?php

namespace App\Services\Books;

use App\Models\DevotionTranslation;
use App\Models\EditorsMessageTranslation;
use App\Services\Content\DevotionRepository;
use App\Services\Translation\BookContentTranslator;
use App\Support\DateInput;
use App\Support\Text;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Checks that one language has the whole month (every day and the Editor's
 * desk) and builds that month's PDF book. The generated book is saved to
 * books/{LANG}/{YEAR}/{LANG}-{MON}-{YEAR}.pdf and served by Downloads. The
 * imported archive PDF in archival/ stays as it is.
 *
 * The Editor's choice, cover verse and last-page text can be uploaded per
 * language. When a language does not have them, the English text is
 * translated into that language.
 */
class MonthlyBookService
{
    public function __construct(
        private DevotionRepository $repository,
        private Text $text,
        private BookLabels $labels,
        private BookHtmlBuilder $html,
        private BookPdfRenderer $renderer,
        private BookExtrasService $extras,
        private BookContentTranslator $translator,
    ) {
    }

    /**
     * Readiness for every active language for one month.
     *
     * @return array<string, mixed>
     */
    public function status(int $year, int $month): array
    {
        $monthYear = strtoupper(DateInput::monthAbbr($month)).$year;
        $languages = [];

        foreach ($this->repository->languages() as $language) {
            $languages[] = $this->languageStatus($language, $year, $month, $monthYear);
        }

        return [
            'year' => $year,
            'month' => $month,
            'month_name' => DateInput::monthName($month),
            'month_year' => $monthYear,
            'languages' => $languages,
        ];
    }

    /**
     * Build the PDF book for one language and one month.
     *
     * @return array{filename: string, archive_path: string, bytes: int, content: string}
     */
    public function generate(int $year, int $month, string $language): array
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(1200);
        }

        @ini_set('max_execution_time', '1200');

        $book = $this->html($year, $month, $language);
        $language = strtolower(trim($language));
        $workDir = storage_path('app/book-tmp');

        if (! is_dir($workDir) && ! @mkdir($workDir, 0775, true) && ! is_dir($workDir)) {
            throw new RuntimeException('The PDF book work folder could not be created.');
        }

        $pdfPath = $workDir.DIRECTORY_SEPARATOR.'book-'.bin2hex(random_bytes(6)).'.pdf';

        try {
            $this->renderer->render($book['html'], $pdfPath);

            $bytes = is_file($pdfPath) ? (string) file_get_contents($pdfPath) : '';

            if ($bytes === '' || strncmp($bytes, '%PDF', 4) !== 0) {
                throw new RuntimeException('The PDF book could not be generated.');
            }

            $saved = $this->store($year, $month, $language, $bytes);

            return [
                'filename' => $saved['filename'],
                'archive_path' => $saved['archive_path'],
                'bytes' => $saved['bytes'],
                'content' => $bytes,
            ];
        } finally {
            @unlink($pdfPath);
        }
    }

    /**
     * Build the book HTML for one language and one month. The admin's browser
     * prints this HTML to PDF, so the server needs no Chrome or proc_open.
     *
     * @return array{filename: string, html: string}
     */
    public function html(int $year, int $month, string $language): array
    {
        $language = strtolower(trim($language));
        $known = collect($this->repository->languages())->firstWhere('code', $language);

        if (! $known) {
            throw ValidationException::withMessages(['language' => ['Choose a supported language.']]);
        }

        $monthYear = strtoupper(DateInput::monthAbbr($month)).$year;
        $status = $this->languageStatus($known, $year, $month, $monthYear);

        if (! $status['complete']) {
            $missing = [];

            if ($status['missing_dates'] !== []) {
                $missing[] = count($status['missing_dates']).' devotion day(s): '.implode(', ', array_slice($status['missing_dates'], 0, 8))
                    .(count($status['missing_dates']) > 8 ? ' …' : '');
            }

            if (! $status['editors_message']['exists'] && ! $status['editors_message']['auto_translate']) {
                $missing[] = "the Editor's desk for {$monthYear}";
            }

            throw ValidationException::withMessages([
                'book' => ["The {$known['name']} book for ".DateInput::monthName($month)." {$year} needs all "
                    .$status['days_in_month'].' devotions and the Editor\'s desk. Missing: '.implode('; ', $missing).'.'],
            ]);
        }

        $collected = $this->collect($language, $year, $month, $monthYear);
        $labels = $this->labels->get($language);
        $editor = $this->resolveEditor($language, $monthYear, $labels);
        $extra = $this->extras->resolve($language, $monthYear);
        $code = strtoupper($language);
        $monthAbbr = strtoupper(DateInput::monthAbbr($month));

        return [
            'filename' => "{$code}-{$monthAbbr}-{$year}.pdf",
            'html' => $this->html->build($language, $year, $month, $collected['devotions'], $editor, $extra),
        ];
    }

    /**
     * Save a PDF that the admin printed from the browser in the same place as
     * a generated book, so the Downloads page offers it.
     *
     * @return array{filename: string, archive_path: string, bytes: int}
     */
    public function storeUploaded(int $year, int $month, string $language, string $bytes): array
    {
        $language = strtolower(trim($language));
        $known = collect($this->repository->languages())->firstWhere('code', $language);

        if (! $known) {
            throw ValidationException::withMessages(['language' => ['Choose a supported language.']]);
        }

        if (strncmp($bytes, '%PDF', 4) !== 0) {
            throw ValidationException::withMessages(['file' => ['The uploaded file is not a PDF. Save the print page as PDF and upload it again.']]);
        }

        return $this->store($year, $month, $language, $bytes);
    }

    /**
     * @return array{filename: string, archive_path: string, bytes: int}
     */
    private function store(int $year, int $month, string $language, string $bytes): array
    {
        $code = strtoupper($language);
        $monthAbbr = strtoupper(DateInput::monthAbbr($month));
        $filename = "{$code}-{$monthAbbr}-{$year}.pdf";
        $prefix = trim((string) config('honey.books.prefix', 'books'), '/');
        $relative = "{$code}/{$year}/{$filename}";
        $disk = Storage::disk((string) config('honey.uploads.archive_disk', 'local'));
        $disk->put("{$prefix}/{$relative}", $bytes);

        return [
            'filename' => $filename,
            'archive_path' => "{$prefix}/{$relative}",
            'bytes' => strlen($bytes),
        ];
    }

    /**
     * @param  array{code: string, name: string, native_name: string}  $language
     * @return array<string, mixed>
     */
    private function languageStatus(array $language, int $year, int $month, string $monthYear): array
    {
        $code = (string) $language['code'];
        $labels = $this->labels->get($code);
        $collected = $this->collect($code, $year, $month, $monthYear);
        $daysInMonth = CarbonImmutable::create($year, $month, 1)->daysInMonth;
        $missingDates = array_column($collected['missing'], 'date');
        $editorExists = $collected['editor']['paragraphs'] !== [];
        $editorAuto = false;

        if (! $editorExists && $code !== 'en') {
            $englishEditor = $this->localEditor('en', $monthYear, $this->labels->get('en'));
            $editorAuto = $englishEditor['paragraphs'] !== [];
        }

        $editorReady = $editorExists || $editorAuto;
        $extras = $this->extras->statusFor($code, $monthYear);
        $codeUpper = strtoupper($code);
        $monthAbbr = strtoupper(DateInput::monthAbbr($month));
        $filename = "{$codeUpper}-{$monthAbbr}-{$year}.pdf";
        $prefix = trim((string) config('honey.books.prefix', 'books'), '/');
        $disk = Storage::disk((string) config('honey.uploads.archive_disk', 'local'));
        $bookPath = "{$prefix}/{$codeUpper}/{$year}/{$filename}";
        $generatedAt = $disk->exists($bookPath) ? $disk->lastModified($bookPath) : null;
        $missing = [];

        if ($missingDates !== []) {
            $missing[] = count($missingDates).' of '.$daysInMonth.' devotions missing';
        }

        if (! $editorReady) {
            $missing[] = "Editor's desk for {$monthYear} missing";
        }

        return [
            'code' => $code,
            'name' => $language['name'],
            'native_name' => $language['native_name'],
            'days_in_month' => $daysInMonth,
            'ready_days' => count($collected['devotions']),
            'missing_dates' => $missingDates,
            'editors_message' => [
                'exists' => $editorExists,
                'auto_translate' => $editorAuto,
                'title' => $editorExists ? (string) $collected['editor']['title'] : null,
                'quote' => $editorExists ? (string) $collected['editor']['quote'] : '',
                'quote_reference' => $editorExists ? (string) $collected['editor']['quote_reference'] : '',
                'content' => $editorExists ? implode("\n\n", $collected['editor']['paragraphs']) : '',
            ],
            'extras' => $extras,
            'complete' => $missingDates === [] && $editorReady,
            'missing' => $missing,
            'generated' => $generatedAt !== null,
            'generated_at' => $generatedAt !== null ? date(DATE_ATOM, (int) $generatedAt) : null,
        ];
    }

    /**
     * Devotions and the Editor's desk for one language only. English falls back
     * to the legacy English tables; other languages never use English devotions.
     *
     * @return array{devotions: array<int, array<string, mixed>>, missing: array<int, array{date: string}>, editor: array{title: string, quote: string, quote_reference: string, paragraphs: array<int, string>}}
     */
    private function collect(string $language, int $year, int $month, string $monthYear): array
    {
        $daysInMonth = CarbonImmutable::create($year, $month, 1)->daysInMonth;
        $start = sprintf('%04d-%02d-01', $year, $month);
        $end = sprintf('%04d-%02d-%02d', $year, $month, $daysInMonth);
        $labels = $this->labels->get($language);

        $translations = DevotionTranslation::with('blocks')
            ->where('language_code', $language)
            ->whereBetween('devotion_date', [$start, $end])
            ->get()
            ->keyBy(fn (DevotionTranslation $translation) => (string) $translation->devotion_date);

        $devotions = [];
        $missing = [];

        for ($day = 1; $day <= $daysInMonth; $day++) {
            $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
            $fields = null;
            $translation = $translations->get($date);

            if ($translation) {
                $blocks = $translation->blocks
                    ->map(fn ($block) => ['type' => (string) $block->type, 'body' => (string) $block->body])
                    ->all();

                if (trim((string) $translation->title) !== '' && $blocks !== []) {
                    $fields = [
                        'read_verse' => (string) ($translation->read_verse ?? ''),
                        'title' => (string) $translation->title,
                        'verse' => (string) ($translation->verse ?? ''),
                        'blocks' => $blocks,
                    ];
                }
            }

            if ($fields === null && $language === 'en') {
                $legacy = $this->repository->legacyDevotionFields($date);

                if ($legacy !== null && trim((string) $legacy['title']) !== '' && $legacy['blocks'] !== []) {
                    $fields = $legacy;
                }
            }

            if ($fields === null) {
                $missing[] = ['date' => $date];

                continue;
            }

            $devotions[] = [
                'date' => $date,
                'day' => $day,
                'weekday' => (int) CarbonImmutable::create($year, $month, $day)->dayOfWeek,
                'read_verse' => (string) $fields['read_verse'],
                'title' => (string) $fields['title'],
                'verse' => (string) $fields['verse'],
                'blocks' => $fields['blocks'],
            ];
        }

        return [
            'devotions' => $devotions,
            'missing' => $missing,
            'editor' => $this->localEditor($language, $monthYear, $labels),
        ];
    }

    /**
     * The Editor's desk stored for this language. English also accepts the
     * legacy editors_message table.
     *
     * @param  array<string, mixed>  $labels
     * @return array{title: string, quote: string, quote_reference: string, paragraphs: array<int, string>}
     */
    private function localEditor(string $language, string $monthYear, array $labels): array
    {
        $editor = ['title' => (string) $labels['editor_title'], 'quote' => '', 'quote_reference' => '', 'paragraphs' => []];
        $editorRow = EditorsMessageTranslation::where('month_year', $monthYear)
            ->where('language_code', $language)
            ->first();

        if ($editorRow && trim((string) $editorRow->content) !== '') {
            $editor = [
                'title' => trim((string) $editorRow->title) !== '' ? (string) $editorRow->title : (string) $labels['editor_title'],
                'quote' => (string) ($editorRow->quote ?? ''),
                'quote_reference' => (string) ($editorRow->quote_reference ?? ''),
                'paragraphs' => $this->text->splitParagraphs((string) $editorRow->content),
            ];
        } elseif ($language === 'en') {
            $legacy = DB::table('editors_message')->where('month_year', $monthYear)->get();

            foreach ($legacy as $row) {
                $content = trim((string) ($row->content ?? ''));

                if ($content !== '' && ! preg_match('/^from the editor$/i', $content)) {
                    $editor['paragraphs'] = $this->text->splitParagraphs($content);

                    break;
                }
            }
        }

        return $editor;
    }

    /**
     * Use the local Editor's desk. When it is missing for another language,
     * translate the English one.
     *
     * @param  array<string, mixed>  $labels
     * @return array{title: string, quote: string, quote_reference: string, paragraphs: array<int, string>}
     */
    private function resolveEditor(string $language, string $monthYear, array $labels): array
    {
        $editor = $this->localEditor($language, $monthYear, $labels);

        if ($editor['paragraphs'] !== [] || $language === 'en') {
            return $editor;
        }

        $englishLabels = $this->labels->get('en');
        $source = $this->localEditor('en', $monthYear, $englishLabels);

        if ($source['paragraphs'] === []) {
            return $editor;
        }

        try {
            $sourceTitle = trim($source['title']);
            $defaultTitles = [
                strtolower((string) $englishLabels['editor_title']),
                "from the editor's desk",
                'from the editor’s desk',
                'from the editor`s desk',
            ];

            $editor['title'] = $sourceTitle !== '' && ! in_array(strtolower($sourceTitle), $defaultTitles, true)
                ? $this->translator->translate($sourceTitle, $language)
                : (string) $labels['editor_title'];
            $editor['quote'] = $this->translator->translate($source['quote'], $language);
            $editor['quote_reference'] = $this->translator->translate($source['quote_reference'], $language);
            $editor['paragraphs'] = array_map(
                fn (string $paragraph) => $this->translator->translate($paragraph, $language),
                $source['paragraphs']
            );
        } catch (Throwable $error) {
            throw new RuntimeException("The English Editor's desk could not be translated. ".$error->getMessage());
        }

        return $editor;
    }
}
