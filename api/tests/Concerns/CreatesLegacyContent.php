<?php

namespace Tests\Concerns;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

trait CreatesLegacyContent
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function insertLegacyDevotion(string $date, array $overrides = []): void
    {
        $row = array_merge([
            'date' => $date,
            'month' => Carbon::parse($date)->format('M'),
            'year' => (int) Carbon::parse($date)->format('Y'),
            'read_verse' => 'Read: John 3:16',
            'title' => 'LEGACY TITLE',
            'verse' => '"For God so loved the world..." — John 3:16',
            'paragraph_1' => "First legacy paragraph.\n\nSecond legacy paragraph.",
            'paragraph_2' => 'Dear friends, legacy application paragraph.',
            'prayer' => 'Dear Lord, legacy prayer. Amen.',
        ], $overrides);

        DB::table('daily_devotion')->insert($row);
    }

    protected function insertLegacyEditor(string $monthYear, string $content): void
    {
        DB::table('editors_message')->insert(['month_year' => $monthYear, 'content' => $content]);
    }

    protected function adminLogin(): string
    {
        return (string) $this->postJson('/api/v1/admin/login', [
            'email' => 'admin@honeydrops.test',
            'password' => 'secret-admin-pass',
        ])->assertOk()->json('token');
    }
}
