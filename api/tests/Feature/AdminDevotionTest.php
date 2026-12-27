<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesLegacyContent;
use Tests\TestCase;

class AdminDevotionTest extends TestCase
{
    use CreatesLegacyContent;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withHeader('Authorization', 'Bearer '.$this->adminLogin());
    }

    public function test_create_and_update_an_english_devotion_by_published_date(): void
    {
        $this->getJson('/api/v1/admin/devotions/2026-12-31?language=en')
            ->assertOk()
            ->assertJsonPath('data.exists', false)
            ->assertJsonPath('data.source', 'empty');

        $payload = [
            'date' => '2026-12-31',
            'language' => 'en',
            'read_verse' => 'Isaiah 9:1-7',
            'title' => 'A NEW YEAR, A NEW SONG',
            'verse' => '"Sing to the Lord a new song." — Psalm 96:1',
            'blocks' => [
                ['type' => 'paragraph', 'body' => 'First paragraph of the devotion.'],
                ['type' => 'paragraph', 'body' => 'Dear friends, second paragraph of the devotion.'],
                ['type' => 'prayer', 'body' => 'Dear Lord, lead us through the year. Amen.'],
            ],
        ];

        $this->postJson('/api/v1/admin/devotions', $payload)
            ->assertCreated()
            ->assertJsonPath('data.exists', true)
            ->assertJsonPath('data.read_verse', 'Read: Isaiah 9:1-7')
            ->assertJsonPath('data.blocks.1.type', 'paragraph');

        $this->assertDatabaseHas('devotion_translations', [
            'devotion_date' => '2026-12-31',
            'language_code' => 'en',
            'title' => 'A NEW YEAR, A NEW SONG',
            'source' => 'admin',
        ]);

        // English is mirrored into the legacy table so the old site keeps working.
        $legacy = DB::table('daily_devotion')->where('date', '2026-12-31')->first();
        $this->assertNotNull($legacy);
        $this->assertSame('Dec', $legacy->month);
        $this->assertSame(2026, (int) $legacy->year);
        $this->assertSame('Read: Isaiah 9:1-7', $legacy->read_verse);
        $this->assertSame('First paragraph of the devotion.', $legacy->paragraph_1);
        $this->assertSame('Dear friends, second paragraph of the devotion.', $legacy->paragraph_2);
        $this->assertSame('Dear Lord, lead us through the year. Amen.', $legacy->prayer);

        // Public API shows the new entry at once (cache version is bumped).
        $this->getJson('/api/v1/devotions/2026-12-31')
            ->assertOk()
            ->assertJsonPath('data.title', 'A NEW YEAR, A NEW SONG')
            ->assertJsonPath('data.read_reference', 'Isaiah 9:1-7')
            ->assertJsonPath('data.is_fallback', false);

        // Duplicate insert is refused.
        $this->postJson('/api/v1/admin/devotions', $payload)->assertStatus(409);

        // Update by published date.
        $update = $payload;
        unset($update['date']);
        $update['title'] = 'A NEW YEAR, A NEW SONG (UPDATED)';
        $update['blocks'] = [
            ['type' => 'paragraph', 'body' => 'Rewritten opening paragraph.'],
            ['type' => 'paragraph', 'body' => 'Rewritten middle paragraph.'],
            ['type' => 'paragraph', 'body' => 'Dear friends, rewritten closing paragraph.'],
            ['type' => 'heading', 'body' => 'A closing thought'],
            ['type' => 'prayer', 'body' => 'Updated prayer. Amen.'],
        ];

        $this->putJson('/api/v1/admin/devotions/2026-12-31', $update)
            ->assertOk()
            ->assertJsonPath('data.title', 'A NEW YEAR, A NEW SONG (UPDATED)')
            ->assertJsonCount(5, 'data.blocks');

        $legacy = DB::table('daily_devotion')->where('date', '2026-12-31')->first();
        $this->assertSame('Rewritten opening paragraph.', $legacy->paragraph_1);
        $this->assertSame("Rewritten middle paragraph.\n\nDear friends, rewritten closing paragraph.", $legacy->paragraph_2);
        $this->assertSame('Updated prayer. Amen.', $legacy->prayer);

        $this->assertDatabaseCount('daily_devotion', 1);

        $this->getJson('/api/v1/devotions/2026-12-31')
            ->assertOk()
            ->assertJsonPath('data.title', 'A NEW YEAR, A NEW SONG (UPDATED)')
            ->assertJsonCount(5, 'data.blocks');

        // Update of a date that does not exist yet.
        $this->putJson('/api/v1/admin/devotions/2026-12-30', $update)->assertNotFound();
    }

    public function test_update_an_existing_legacy_row_after_backfill(): void
    {
        $this->insertLegacyDevotion('2026-12-25');
        Artisan::call('honeydrops:backfill');

        $this->getJson('/api/v1/admin/devotions/2026-12-25?language=en')
            ->assertOk()
            ->assertJsonPath('data.exists', true)
            ->assertJsonPath('data.source', 'translation')
            ->assertJsonPath('data.title', 'LEGACY TITLE')
            ->assertJsonCount(4, 'data.blocks');

        $this->putJson('/api/v1/admin/devotions/2026-12-25', [
            'language' => 'en',
            'read_verse' => 'Read: John 3:16',
            'title' => 'UPDATED CHRISTMAS TITLE',
            'verse' => 'Updated verse',
            'blocks' => [
                ['type' => 'paragraph', 'body' => 'New body text.'],
                ['type' => 'prayer', 'body' => 'New prayer. Amen.'],
            ],
        ])->assertOk();

        $legacy = DB::table('daily_devotion')->where('date', '2026-12-25')->first();
        $this->assertSame('UPDATED CHRISTMAS TITLE', $legacy->title);
        $this->assertSame('New body text.', $legacy->paragraph_1);
        $this->assertSame('', $legacy->paragraph_2);
        $this->assertSame('New prayer. Amen.', $legacy->prayer);
    }

    public function test_a_new_language_uses_legacy_english_as_template_and_does_not_touch_legacy(): void
    {
        $this->insertLegacyDevotion('2026-12-25');
        Artisan::call('honeydrops:backfill');

        $this->getJson('/api/v1/admin/devotions/2026-12-25?language=ta')
            ->assertOk()
            ->assertJsonPath('data.exists', false)
            ->assertJsonPath('data.source', 'legacy_fallback')
            ->assertJsonPath('data.title', 'LEGACY TITLE');

        $this->postJson('/api/v1/admin/devotions', [
            'date' => '2026-12-25',
            'language' => 'ta',
            'read_verse' => 'Read: ஏசாயா 9:1-7',
            'title' => 'தமிழ் தலைப்பு',
            'verse' => 'தமிழ் வசனம்',
            'blocks' => [
                ['type' => 'paragraph', 'body' => 'தமிழ் பத்தி ஒன்று.'],
                ['type' => 'prayer', 'body' => 'தமிழ் ஜெபம். ஆமென்.'],
            ],
        ])->assertCreated();

        $legacy = DB::table('daily_devotion')->where('date', '2026-12-25')->first();
        $this->assertSame('LEGACY TITLE', $legacy->title);

        $this->getJson('/api/v1/devotions/2026-12-25?language=ta')
            ->assertOk()
            ->assertJsonPath('data.language', 'ta')
            ->assertJsonPath('data.is_fallback', false)
            ->assertJsonPath('data.title', 'தமிழ் தலைப்பு');

        $this->getJson('/api/v1/devotions/2026-12-25?language=en')
            ->assertOk()
            ->assertJsonPath('data.title', 'LEGACY TITLE');
    }

    public function test_validation_errors_are_reported(): void
    {
        $this->postJson('/api/v1/admin/devotions', [
            'date' => '2026-12-31',
            'language' => 'en',
            'title' => '',
            'blocks' => [],
        ])->assertStatus(422)->assertJsonValidationErrors(['title', 'blocks']);

        $this->postJson('/api/v1/admin/devotions', [
            'date' => '2026-12-31',
            'language' => 'en',
            'title' => 'Title',
            'blocks' => [['type' => 'paragraph', 'body' => '   ']],
        ])->assertStatus(422)->assertJsonValidationErrors(['blocks.0.body']);

        $this->postJson('/api/v1/admin/devotions', [
            'date' => '2026-12-31',
            'language' => 'xx',
            'title' => 'Title',
            'blocks' => [['type' => 'paragraph', 'body' => 'Text']],
        ])->assertStatus(422)->assertJsonValidationErrors(['language']);

        $this->postJson('/api/v1/admin/devotions', [
            'date' => '2026-02-31',
            'language' => 'en',
            'title' => 'Title',
            'blocks' => [['type' => 'paragraph', 'body' => 'Text']],
        ])->assertStatus(422)->assertJsonValidationErrors(['date']);
    }

    public function test_month_overview_lists_dates_and_language_status(): void
    {
        $this->insertLegacyDevotion('2026-12-24');
        $this->insertLegacyDevotion('2026-12-25');
        Artisan::call('honeydrops:backfill');

        $this->postJson('/api/v1/admin/devotions', [
            'date' => '2026-12-25',
            'language' => 'ta',
            'title' => 'தமிழ் தலைப்பு',
            'blocks' => [['type' => 'paragraph', 'body' => 'தமிழ் பத்தி.']],
        ])->assertCreated();

        $response = $this->getJson('/api/v1/admin/devotions?month=12&year=2026')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.languages.0.code', 'en')
            ->assertJsonPath('data.0.date', '2026-12-24')
            ->assertJsonPath('data.0.languages.0.exists', true)
            ->assertJsonPath('data.1.languages.0.title', 'LEGACY TITLE')
            ->assertJsonPath('data.1.languages.1.exists', true)
            ->assertJsonPath('data.1.languages.1.title', 'தமிழ் தலைப்பு')
            ->assertJsonPath('data.1.languages.2.exists', false);
    }
}
