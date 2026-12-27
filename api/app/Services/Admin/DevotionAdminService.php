<?php

namespace App\Services\Admin;

use App\Models\DevotionTranslation;
use App\Services\Content\ContentCache;
use App\Services\Content\DevotionRepository;
use App\Support\Text;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Write side for devotions. Each save writes the translation and its blocks,
 * mirrors English into the legacy table, then bumps the cache version.
 */
class DevotionAdminService
{
    public function __construct(
        private ContentCache $cache,
        private LegacyMirror $mirror,
        private DevotionRepository $repository,
        private Text $text,
    ) {
    }

    public function exists(string $date, string $language): bool
    {
        return DevotionTranslation::where('devotion_date', $date)->where('language_code', $language)->exists();
    }

    /**
     * Data for the admin form. When a translation is missing, English legacy
     * content is offered as a starting point (source = legacy_fallback).
     */
    public function getForEdit(string $date, string $language): array
    {
        $translation = DevotionTranslation::with('blocks')
            ->where('devotion_date', $date)
            ->where('language_code', $language)
            ->first();

        $legacyExists = DB::table('daily_devotion')->where('date', $date)->exists();

        if ($translation) {
            return [
                'date' => $date,
                'language' => $language,
                'exists' => true,
                'legacy_exists' => $legacyExists,
                'source' => 'translation',
                'read_verse' => (string) ($translation->read_verse ?? ''),
                'title' => (string) ($translation->title ?? ''),
                'verse' => (string) ($translation->verse ?? ''),
                'blocks' => $translation->blocks->map(fn ($b) => ['type' => $b->type, 'body' => $b->body])->all(),
                'updated_at' => $translation->updated_at?->toIso8601String(),
            ];
        }

        $legacy = $this->repository->legacyDevotionFields($date);

        if ($legacy) {
            return [
                'date' => $date,
                'language' => $language,
                'exists' => false,
                'legacy_exists' => true,
                'source' => 'legacy_fallback',
                'read_verse' => $legacy['read_verse'],
                'title' => $legacy['title'],
                'verse' => $legacy['verse'],
                'blocks' => $legacy['blocks'],
                'updated_at' => null,
            ];
        }

        return [
            'date' => $date,
            'language' => $language,
            'exists' => false,
            'legacy_exists' => false,
            'source' => 'empty',
            'read_verse' => '',
            'title' => '',
            'verse' => '',
            'blocks' => [],
            'updated_at' => null,
        ];
    }

    /**
     * @param  array{read_verse?: ?string, title?: ?string, verse?: ?string, blocks?: array<int, array{type: string, body: string}>}  $data
     * @return array{read_verse: string, title: string, verse: string, blocks: array<int, array{type: string, body: string}>}
     */
    public function normalize(array $data): array
    {
        $blocks = [];

        foreach ($data['blocks'] ?? [] as $block) {
            $body = trim($this->text->normalizeNewlines((string) ($block['body'] ?? '')));

            if ($body === '') {
                continue;
            }

            $blocks[] = ['type' => (string) ($block['type'] ?? 'paragraph'), 'body' => $body];
        }

        return [
            'read_verse' => $this->text->withReadPrefix((string) ($data['read_verse'] ?? '')),
            'title' => trim((string) ($data['title'] ?? '')),
            'verse' => trim((string) ($data['verse'] ?? '')),
            'blocks' => $blocks,
        ];
    }

    /**
     * Create or update one translation by date and language.
     *
     * @param  array{read_verse: string, title: string, verse: string, blocks: array<int, array{type: string, body: string}>}  $fields
     */
    public function write(string $date, string $language, array $fields, string $source): DevotionTranslation
    {
        $translation = DB::transaction(function () use ($date, $language, $fields, $source) {
            $translation = DevotionTranslation::firstOrNew([
                'devotion_date' => $date,
                'language_code' => $language,
            ]);

            $translation->fill([
                'read_verse' => $fields['read_verse'],
                'title' => $fields['title'],
                'verse' => $fields['verse'],
                'source' => $source,
            ])->save();

            $translation->blocks()->delete();

            foreach ($fields['blocks'] as $index => $block) {
                $translation->blocks()->create([
                    'position' => $index + 1,
                    'type' => $block['type'],
                    'body' => $block['body'],
                ]);
            }

            if ($language === 'en') {
                $this->mirror->syncEnglishDevotion($date, $fields);
            }

            return $translation;
        });

        $this->cache->bump();

        return $translation->load('blocks');
    }

    /**
     * Month view for the admin panel: every date with its language status.
     */
    public function monthOverview(int $year, int $month): array
    {
        $languages = $this->repository->languages();
        $start = sprintf('%04d-%02d-01', $year, $month);
        $end = CarbonImmutable::create($year, $month, 1)->endOfMonth()->toDateString();

        $legacyDates = DB::table('daily_devotion')->whereBetween('date', [$start, $end])
            ->pluck('date')->map(fn ($date) => (string) $date)->all();

        $translations = DevotionTranslation::whereBetween('devotion_date', [$start, $end])
            ->get(['devotion_date', 'language_code', 'title']);

        $dates = array_values(array_unique(array_merge(
            $legacyDates,
            $translations->map(fn ($t) => (string) $t->devotion_date)->all()
        )));

        sort($dates);

        $byDate = [];

        foreach ($translations as $translation) {
            $byDate[(string) $translation->devotion_date][$translation->language_code] = (string) ($translation->title ?? '');
        }

        $rows = [];

        foreach ($dates as $date) {
            $row = [
                'date' => $date,
                'legacy_exists' => in_array($date, $legacyDates, true),
                'languages' => [],
            ];

            foreach ($languages as $language) {
                $exists = isset($byDate[$date][$language['code']]);

                $row['languages'][] = [
                    'code' => $language['code'],
                    'name' => $language['name'],
                    'native_name' => $language['native_name'],
                    'exists' => $exists,
                    'title' => $exists ? $byDate[$date][$language['code']] : null,
                ];
            }

            $rows[] = $row;
        }

        return [
            'rows' => $rows,
            'languages' => $languages,
            'days_in_month' => CarbonImmutable::create($year, $month, 1)->daysInMonth,
        ];
    }
}
