<?php

namespace App\Console\Commands;

use App\Models\DevotionTranslation;
use App\Models\EditorsMessageTranslation;
use App\Models\Language;
use App\Models\Setting;
use App\Services\Content\ContentCache;
use App\Support\DateInput;
use App\Support\Text;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BackfillLegacyContent extends Command
{
    protected $signature = 'honeydrops:backfill {--force : Replace English translations that already exist}';

    protected $description = 'Copy legacy daily_devotion and editors_message rows into the translation tables (English)';

    public function handle(ContentCache $cache, Text $text): int
    {
        foreach ((array) config('honey.languages') as $language) {
            Language::updateOrCreate(['code' => $language['code']], $language + ['is_active' => true]);
        }

        Setting::firstOrCreate(['name' => 'data_version'], ['value' => '1']);

        $force = (bool) $this->option('force');
        $written = 0;
        $skipped = 0;
        $empty = 0;

        DB::table('daily_devotion')->orderBy('id')->chunkById(400, function ($rows) use (&$written, &$skipped, &$empty, $force, $text) {
            foreach ($rows as $row) {
                $date = substr((string) $row->date, 0, 10);

                if (! DateInput::isValidDate($date)) {
                    continue;
                }

                $exists = DevotionTranslation::where('devotion_date', $date)->where('language_code', 'en')->exists();

                if ($exists && ! $force) {
                    $skipped++;
                    continue;
                }

                $blocks = [];
                $paragraphs = [
                    'paragraph_1' => $text->fixMojibake((string) ($row->paragraph_1 ?? '')),
                    'paragraph_2' => $text->fixMojibake((string) ($row->paragraph_2 ?? '')),
                ];

                $prayer = trim($text->fixMojibake((string) ($row->prayer ?? '')));
                $prayerBody = $prayer === '' ? '' : $text->collapseSpaces($prayer);

                // The old export kept the prayer at the end of paragraph_2 too, with its line
                // breaks intact (the prayer column lost the spaces at those breaks). Move that
                // clean copy into the prayer block so the prayer is not shown twice.
                if ($prayer !== '') {
                    [$paragraphs['paragraph_2'], $copy] = $this->detachPrayerCopy(
                        $text->normalizeNewlines($paragraphs['paragraph_2']),
                        $prayer
                    );

                    if ($copy !== null) {
                        $prayerBody = $text->collapseSpaces($copy);
                    }
                }

                foreach ($paragraphs as $raw) {
                    foreach ($text->splitParagraphs($raw) as $paragraph) {
                        $blocks[] = ['type' => 'paragraph', 'body' => $paragraph];
                    }
                }

                if ($prayerBody !== '') {
                    $blocks[] = ['type' => 'prayer', 'body' => $prayerBody];
                }

                if ($blocks === []) {
                    $empty++;
                    continue;
                }

                DB::transaction(function () use ($date, $row, $blocks, $text) {
                    $translation = DevotionTranslation::firstOrNew([
                        'devotion_date' => $date,
                        'language_code' => 'en',
                    ]);

                    $translation->fill([
                        'read_verse' => $text->fixMojibake((string) ($row->read_verse ?? '')),
                        'title' => $text->fixMojibake((string) ($row->title ?? '')),
                        'verse' => $text->fixMojibake((string) ($row->verse ?? '')),
                        'source' => 'legacy',
                    ])->save();

                    $translation->blocks()->delete();

                    foreach ($blocks as $index => $block) {
                        $translation->blocks()->create([
                            'position' => $index + 1,
                            'type' => $block['type'],
                            'body' => $block['body'],
                        ]);
                    }
                });

                $written++;
            }
        });

        $editors = 0;

        foreach (DB::table('editors_message')->get() as $row) {
            $content = trim((string) ($row->content ?? ''));

            if ($content === '' || preg_match('/^from the editor$/i', $content)) {
                continue;
            }

            $monthYear = DateInput::normalizeMonthYear((string) $row->month_year);

            if ($monthYear === null) {
                continue;
            }

            $existing = EditorsMessageTranslation::where('month_year', $monthYear)->where('language_code', 'en')->first();

            // Without --force keep any existing letter. With --force replace only legacy copies,
            // never a letter that was imported from a PDF/JSON upload.
            if ($existing !== null && (! $force || $existing->source !== 'legacy')) {
                continue;
            }

            EditorsMessageTranslation::updateOrCreate(
                ['month_year' => $monthYear, 'language_code' => 'en'],
                [
                    'title' => "From the Editor's Desk",
                    'content' => $text->normalizeNewlines($content),
                    'source' => 'legacy',
                ]
            );

            $editors++;
        }

        $cache->bump();

        $this->info("English devotions written: {$written}; already present and skipped: {$skipped}; rows with no text: {$empty}; editor messages: {$editors}.");

        return self::SUCCESS;
    }

    /**
     * Remove a trailing copy of the prayer from a paragraph, ignoring whitespace differences.
     * Returns the remaining paragraph and the copy found (null when the paragraph does not end with it).
     *
     * @return array{0: string, 1: string|null}
     */
    private function detachPrayerCopy(string $paragraph, string $prayer): array
    {
        $target = preg_split('//u', preg_replace('/\s+/u', '', $prayer) ?? '', -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $chars = preg_split('//u', $paragraph, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($target === [] || $chars === []) {
            return [$paragraph, null];
        }

        $j = count($target) - 1;

        for ($i = count($chars) - 1; $i >= 0 && $j >= 0; $i--) {
            if (preg_match('/^\s$/u', $chars[$i])) {
                continue;
            }

            if ($chars[$i] !== $target[$j]) {
                return [$paragraph, null];
            }

            if ($j === 0) {
                $copy = trim(implode('', array_slice($chars, $i)));
                $remaining = trim(implode('', array_slice($chars, 0, $i)));

                return [$remaining, $copy];
            }

            $j--;
        }

        return [$paragraph, null];
    }
}
