<?php

namespace App\Services\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Keeps the old tables in step with English edits, so the legacy site and
 * legacy API clients keep working while the new tables are the source of truth.
 */
class LegacyMirror
{
    /**
     * @param  array{read_verse: string, title: string, verse: string, blocks: array<int, array{type: string, body: string}>}  $fields
     */
    public function syncEnglishDevotion(string $date, array $fields): void
    {
        $paragraphs = [];
        $prayer = '';

        foreach ($fields['blocks'] as $block) {
            if ($block['type'] === 'paragraph') {
                $paragraphs[] = $block['body'];
            } elseif ($block['type'] === 'prayer' && $prayer === '') {
                $prayer = $block['body'];
            }
        }

        $row = [
            'date' => $date,
            'month' => CarbonImmutable::parse($date)->format('M'),
            'year' => (int) CarbonImmutable::parse($date)->format('Y'),
            'read_verse' => $fields['read_verse'],
            'title' => $fields['title'],
            'verse' => $fields['verse'],
            'paragraph_1' => $paragraphs[0] ?? '',
            'paragraph_2' => implode("\n\n", array_slice($paragraphs, 1)),
            'prayer' => $prayer,
        ];

        $existingId = DB::table('daily_devotion')->where('date', $date)->orderBy('id')->value('id');

        if ($existingId) {
            DB::table('daily_devotion')->where('id', $existingId)->update($row);
        } else {
            DB::table('daily_devotion')->insert($row);
        }
    }

    public function syncEnglishEditorsMessage(string $monthYear, string $content): void
    {
        DB::table('editors_message')->where('month_year', $monthYear)->delete();
        DB::table('editors_message')->insert(['month_year' => $monthYear, 'content' => $content]);
    }
}
