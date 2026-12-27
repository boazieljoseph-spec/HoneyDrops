<?php

namespace App\Services\Content;

use App\Models\DevotionTranslation;
use App\Models\EditorsMessageTranslation;
use App\Models\Language;
use App\Support\DateInput;
use App\Support\Text;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Read side of the content API. Results are cached with a data version.
 * English is the fallback language when a translation is missing.
 */
class DevotionRepository
{
    public function __construct(private ContentCache $cache, private Text $text)
    {
    }

    /**
     * @return array<int, array{code: string, name: string, native_name: string, direction: string}>
     */
    public function languages(): array
    {
        return $this->cache->remember('languages', fn () => Language::where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Language $language) => [
                'code' => $language->code,
                'name' => $language->name,
                'native_name' => $language->native_name,
                'direction' => $language->direction,
            ])
            ->all());
    }

    /**
     * @return array<int, string>
     */
    public function languageCodes(): array
    {
        return array_column($this->languages(), 'code');
    }

    public function legacyDevotionFields(string $date): ?array
    {
        $row = DB::table('daily_devotion')->where('date', $date)->orderBy('id')->first();

        if (! $row) {
            return null;
        }

        $blocks = [];

        foreach ([(string) ($row->paragraph_1 ?? ''), (string) ($row->paragraph_2 ?? '')] as $raw) {
            foreach ($this->text->splitParagraphs($this->text->fixMojibake($raw)) as $paragraph) {
                $blocks[] = ['type' => 'paragraph', 'body' => $paragraph];
            }
        }

        $prayer = trim($this->text->fixMojibake((string) ($row->prayer ?? '')));

        if ($prayer !== '') {
            $blocks[] = ['type' => 'prayer', 'body' => $prayer];
        }

        return [
            'read_verse' => $this->text->fixMojibake((string) ($row->read_verse ?? '')),
            'title' => $this->text->fixMojibake((string) ($row->title ?? '')),
            'verse' => $this->text->fixMojibake((string) ($row->verse ?? '')),
            'blocks' => $blocks,
        ];
    }

    public function find(string $date, string $language): ?array
    {
        return $this->cache->remember("devotion:{$date}:{$language}", function () use ($date, $language) {
            $translations = DevotionTranslation::with('blocks')
                ->where('devotion_date', $date)
                ->whereIn('language_code', array_unique([$language, 'en']))
                ->get()
                ->keyBy('language_code');

            $available = DevotionTranslation::where('devotion_date', $date)
                ->pluck('language_code')->unique()->values()->all();

            $used = $translations->get($language) ?? $translations->get('en');

            if ($used) {
                $blocks = $used->blocks
                    ->map(fn ($block) => ['type' => $block->type, 'body' => $block->body])
                    ->all();

                return $this->presentFields($date, $used->language_code, $language, $used->language_code !== $language, $available, [
                    'read_verse' => (string) ($used->read_verse ?? ''),
                    'title' => (string) ($used->title ?? ''),
                    'verse' => (string) ($used->verse ?? ''),
                    'blocks' => $blocks,
                ]);
            }

            // The date is not in the new tables yet: read the legacy English row.
            $legacy = $this->legacyDevotionFields($date);

            if (! $legacy) {
                return null;
            }

            return $this->presentFields($date, 'en', $language, $language !== 'en', ['en'], $legacy);
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function byMonth(int $year, int $month, string $language): array
    {
        return $this->cache->remember("devotions:{$year}-{$month}:{$language}", function () use ($year, $month, $language) {
            $start = sprintf('%04d-%02d-01', $year, $month);
            $end = CarbonImmutable::create($year, $month, 1)->endOfMonth()->toDateString();

            $rows = DevotionTranslation::whereBetween('devotion_date', [$start, $end])
                ->whereIn('language_code', array_unique([$language, 'en']))
                ->get(['devotion_date', 'language_code', 'read_verse', 'title']);

            $byDate = [];

            foreach ($rows as $row) {
                $byDate[(string) $row->devotion_date][$row->language_code] = $row;
            }

            $items = [];

            foreach ($byDate as $date => $languages) {
                $used = $languages[$language] ?? $languages['en'] ?? null;

                if (! $used) {
                    continue;
                }

                $readVerse = (string) ($used->read_verse ?? '');

                $items[$date] = [
                    'date' => $date,
                    'language' => $used->language_code,
                    'is_fallback' => $used->language_code !== $language,
                    'title' => (string) ($used->title ?? ''),
                    'read_verse' => $readVerse,
                    'read_reference' => $this->text->stripReadPrefix($readVerse),
                ];
            }

            foreach (DB::table('daily_devotion')->whereBetween('date', [$start, $end])->orderBy('date')->get(['date', 'read_verse', 'title']) as $row) {
                $date = (string) $row->date;

                if (isset($items[$date])) {
                    continue;
                }

                $readVerse = $this->text->fixMojibake((string) $row->read_verse);

                $items[$date] = [
                    'date' => $date,
                    'language' => 'en',
                    'is_fallback' => $language !== 'en',
                    'title' => $this->text->fixMojibake((string) $row->title),
                    'read_verse' => $readVerse,
                    'read_reference' => $this->text->stripReadPrefix($readVerse),
                ];
            }

            ksort($items);

            return array_values($items);
        });
    }

    /**
     * Days that have a devotion in the requested language (native) or in English (available).
     *
     * @return array<int, array{date: string, native: bool, available: bool}>
     */
    public function calendar(int $year, int $month, string $language): array
    {
        return $this->cache->remember("calendar:{$year}-{$month}:{$language}", function () use ($year, $month, $language) {
            $start = sprintf('%04d-%02d-01', $year, $month);
            $end = CarbonImmutable::create($year, $month, 1)->endOfMonth()->toDateString();

            $map = [];

            $rows = DevotionTranslation::whereBetween('devotion_date', [$start, $end])
                ->whereIn('language_code', array_unique([$language, 'en']))
                ->get(['devotion_date', 'language_code']);

            foreach ($rows as $row) {
                $map[(string) $row->devotion_date][$row->language_code] = true;
            }

            foreach (DB::table('daily_devotion')->whereBetween('date', [$start, $end])->pluck('date') as $date) {
                $date = (string) $date;

                if (! isset($map[$date])) {
                    $map[$date]['en'] = true;
                }
            }

            $days = [];

            foreach ($map as $date => $languages) {
                $native = isset($languages[$language]);
                $english = isset($languages['en']);

                $days[] = ['date' => $date, 'native' => $native, 'available' => $native || $english];
            }

            usort($days, fn ($a, $b) => strcmp($a['date'], $b['date']));

            return $days;
        });
    }

    /**
     * @return array<int, array{month_year: string, sort: string, languages: array<int, string>}>
     */
    public function editorMessages(): array
    {
        return $this->cache->remember('editors-messages', function () {
            $map = [];

            foreach (EditorsMessageTranslation::orderBy('month_year')->get(['month_year', 'language_code']) as $row) {
                $map[$row->month_year][] = $row->language_code;
            }

            foreach (DB::table('editors_message')->get(['month_year', 'content']) as $row) {
                $content = trim((string) ($row->content ?? ''));

                if ($content === '' || preg_match('/^from the editor$/i', $content)) {
                    continue;
                }

                $normalized = DateInput::normalizeMonthYear((string) $row->month_year);

                if ($normalized !== null) {
                    $map[$normalized][] = 'en';
                }
            }

            $items = [];

            foreach ($map as $monthYear => $languages) {
                $sort = DateInput::monthYearSortKey((string) $monthYear);

                if ($sort === null) {
                    continue;
                }

                $items[] = [
                    'month_year' => (string) $monthYear,
                    'sort' => $sort,
                    'languages' => array_values(array_unique($languages)),
                ];
            }

            usort($items, fn ($a, $b) => strcmp($b['sort'], $a['sort']));

            return $items;
        });
    }

    public function findEditorMessage(string $monthYear, string $language): ?array
    {
        $normalized = DateInput::normalizeMonthYear($monthYear);

        if ($normalized === null) {
            return null;
        }

        return $this->cache->remember("editor:{$normalized}:{$language}", function () use ($normalized, $language) {
            $rows = EditorsMessageTranslation::where('month_year', $normalized)
                ->whereIn('language_code', array_unique([$language, 'en']))
                ->get()
                ->keyBy('language_code');

            $available = EditorsMessageTranslation::where('month_year', $normalized)
                ->pluck('language_code')->unique()->values()->all();

            $used = $rows->get($language) ?? $rows->get('en');

            if ($used) {
                return $this->presentEditor(
                    $normalized,
                    $used->language_code,
                    $language,
                    $used->language_code !== $language,
                    $available,
                    (string) ($used->title ?? ''),
                    (string) ($used->quote ?? ''),
                    (string) ($used->quote_reference ?? ''),
                    (string) $used->content
                );
            }

            foreach (DB::table('editors_message')->where('month_year', $normalized)->get() as $legacy) {
                $content = trim((string) ($legacy->content ?? ''));

                if ($content !== '' && ! preg_match('/^from the editor$/i', $content)) {
                    return $this->presentEditor($normalized, 'en', $language, $language !== 'en', ['en'], '', '', '', $content);
                }
            }

            return null;
        });
    }

    /**
     * @param  array<int, array{type: string, body: string}>  $blocks
     * @param  array<int, string>  $available
     */
    private function presentFields(string $date, string $language, string $requested, bool $isFallback, array $available, array $fields): array
    {
        $blocks = array_values($fields['blocks']);
        $paragraphs = [];
        $prayer = '';

        foreach ($blocks as $block) {
            if ($block['type'] === 'paragraph') {
                $paragraphs[] = $block['body'];
            } elseif ($block['type'] === 'prayer' && $prayer === '') {
                $prayer = $block['body'];
            }
        }

        $readVerse = $fields['read_verse'];

        return [
            'date' => $date,
            'language' => $language,
            'requested_language' => $requested,
            'is_fallback' => $isFallback,
            'read_verse' => $readVerse,
            'read_reference' => $this->text->stripReadPrefix($readVerse),
            'title' => $fields['title'],
            'verse' => $fields['verse'],
            'read_minutes' => $this->text->readingMinutes($blocks),
            'blocks' => $blocks,
            'available_languages' => array_values($available),
            // Legacy field names kept so old clients keep working.
            'read' => $readVerse,
            'sub_title' => $fields['verse'],
            'paragraph_1' => $paragraphs[0] ?? '',
            'paragraph_2' => implode("\n\n", array_slice($paragraphs, 1)),
            'prayer' => $prayer,
        ];
    }

    /**
     * @param  array<int, string>  $available
     */
    private function presentEditor(string $monthYear, string $language, string $requested, bool $isFallback, array $available, string $title, string $quote, string $quoteReference, string $content): array
    {
        $content = trim($this->text->normalizeNewlines($content));

        return [
            'month_year' => $monthYear,
            'language' => $language,
            'requested_language' => $requested,
            'is_fallback' => $isFallback,
            'title' => $title,
            'quote' => $quote,
            'quote_reference' => $quoteReference,
            'content' => $content,
            'paragraphs' => $this->text->splitParagraphs($content),
            'available_languages' => array_values($available),
        ];
    }
}
