<?php

namespace Tests\Feature;

use App\Models\DevotionTranslation;
use App\Services\Content\ContentCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesLegacyContent;
use Tests\TestCase;

class PublicApiTest extends TestCase
{
    use CreatesLegacyContent;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_languages_returns_the_four_seeded_languages(): void
    {
        $this->getJson('/api/v1/languages')
            ->assertOk()
            ->assertJsonCount(4, 'data')
            ->assertJsonPath('data.0.code', 'en')
            ->assertJsonPath('data.1.native_name', 'தமிழ்');
    }

    public function test_today_reads_a_legacy_row_when_no_translation_exists_yet(): void
    {
        Carbon::setTestNow('2026-12-25 07:00:00');
        $this->insertLegacyDevotion('2026-12-25');

        $response = $this->getJson('/api/v1/devotions/today')
            ->assertOk()
            ->assertJsonPath('data.date', '2026-12-25')
            ->assertJsonPath('data.title', 'LEGACY TITLE')
            ->assertJsonPath('data.is_fallback', false)
            ->assertJsonPath('data.blocks.0.type', 'paragraph')
            ->assertJsonPath('data.blocks.0.body', 'First legacy paragraph.')
            ->assertJsonPath('data.blocks.3.type', 'prayer')
            ->assertJsonPath('data.read', 'Read: John 3:16')
            ->assertJsonPath('data.sub_title', '"For God so loved the world..." — John 3:16')
            ->assertJsonPath('data.paragraph_1', 'First legacy paragraph.')
            ->assertJsonPath('data.paragraph_2', "Second legacy paragraph.\n\nDear friends, legacy application paragraph.")
            ->assertJsonPath('data.prayer', 'Dear Lord, legacy prayer. Amen.');
    }

    public function test_today_returns_404_when_nothing_is_published(): void
    {
        Carbon::setTestNow('2026-12-25 07:00:00');

        $this->getJson('/api/v1/devotions/today')->assertNotFound();
    }

    public function test_backfill_moves_legacy_rows_into_translations_and_repairs_mojibake(): void
    {
        $this->insertLegacyDevotion('2026-12-24', [
            'read_verse' => 'Read: Luke 1:39â€“45',
            'title' => 'MARYâ€™S FAITH',
        ]);

        Artisan::call('honeydrops:backfill');

        $translation = DevotionTranslation::with('blocks')->where('devotion_date', '2026-12-24')->where('language_code', 'en')->first();
        $this->assertNotNull($translation);
        $this->assertSame('MARY’S FAITH', $translation->title);
        $this->assertSame('Read: Luke 1:39–45', $translation->read_verse);
        $this->assertCount(4, $translation->blocks);

        $this->getJson('/api/v1/devotions/2026-12-24')
            ->assertOk()
            ->assertJsonPath('data.title', 'MARY’S FAITH')
            ->assertJsonPath('data.read_reference', 'Luke 1:39–45')
            ->assertJsonPath('data.available_languages', ['en']);
    }

    public function test_backfill_moves_the_prayer_copy_out_of_paragraph_two_and_keeps_clean_spacing(): void
    {
        $this->insertLegacyDevotion('2026-12-25', [
            'paragraph_2' => "Dear friends, apply the Word today.\n\nDear Lord, You are the God of eternity who became the Babe\nof Bethlehem and brought liberty. Amen.",
            'prayer' => 'Dear Lord, You are the God of eternity who became the Babeof Bethlehem and brought liberty. Amen.',
        ]);

        Artisan::call('honeydrops:backfill');

        $blocks = DevotionTranslation::with('blocks')->where('devotion_date', '2026-12-25')->firstOrFail()->blocks;
        $this->assertSame(['paragraph', 'paragraph', 'paragraph', 'prayer'], $blocks->pluck('type')->all());
        $this->assertSame('Dear friends, apply the Word today.', $blocks[2]->body);
        $this->assertSame('Dear Lord, You are the God of eternity who became the Babe of Bethlehem and brought liberty. Amen.', $blocks[3]->body);
        $this->assertStringNotContainsString('Dear Lord', $blocks[2]->body);
    }

    public function test_backfill_is_idempotent_and_does_not_overwrite_without_force(): void
    {
        $this->insertLegacyDevotion('2026-12-24');
        Artisan::call('honeydrops:backfill');
        DB::table('devotion_translations')->where('devotion_date', '2026-12-24')->update(['title' => 'EDITED TITLE']);

        Artisan::call('honeydrops:backfill');
        $this->assertDatabaseHas('devotion_translations', ['devotion_date' => '2026-12-24', 'title' => 'EDITED TITLE']);

        Artisan::call('honeydrops:backfill', ['--force' => true]);
        $this->assertDatabaseHas('devotion_translations', ['devotion_date' => '2026-12-24', 'title' => 'LEGACY TITLE']);
    }

    public function test_missing_language_falls_back_to_english(): void
    {
        $this->insertLegacyDevotion('2026-12-25');
        Artisan::call('honeydrops:backfill');

        $this->getJson('/api/v1/devotions/2026-12-25?language=ta')
            ->assertOk()
            ->assertJsonPath('data.language', 'en')
            ->assertJsonPath('data.requested_language', 'ta')
            ->assertJsonPath('data.is_fallback', true)
            ->assertJsonPath('data.title', 'LEGACY TITLE');

        $translation = DevotionTranslation::create([
            'devotion_date' => '2026-12-25',
            'language_code' => 'ta',
            'read_verse' => 'Read: ஏசாயா 9:1-7',
            'title' => 'தமிழ் தலைப்பு',
            'verse' => 'தமிழ் வசனம்',
            'source' => 'admin',
        ]);
        $translation->blocks()->create(['position' => 1, 'type' => 'paragraph', 'body' => 'தமிழ் பத்தி.']);
        $translation->blocks()->create(['position' => 2, 'type' => 'prayer', 'body' => 'தமிழ் ஜெபம். ஆமென்.']);
        app(ContentCache::class)->bump(); // writes go through the admin service, which bumps the version

        $this->getJson('/api/v1/devotions/2026-12-25?language=ta')
            ->assertOk()
            ->assertJsonPath('data.language', 'ta')
            ->assertJsonPath('data.is_fallback', false)
            ->assertJsonPath('data.title', 'தமிழ் தலைப்பு')
            ->assertJsonPath('data.blocks.1.type', 'prayer');
    }

    public function test_unknown_language_and_bad_dates_are_rejected(): void
    {
        $this->getJson('/api/v1/devotions/2026-12-25?language=xx')->assertStatus(422);

        $this->insertLegacyDevotion('2026-12-25');
        $this->getJson('/api/v1/devotions/2026-12-26')->assertNotFound();
        $this->getJson('/api/v1/devotions/2026-02-31')->assertNotFound();
    }

    public function test_month_list_and_calendar_report_fallback_days(): void
    {
        $this->insertLegacyDevotion('2026-12-24', ['title' => 'CHRISTMAS EVE']);
        $this->insertLegacyDevotion('2026-12-25', ['title' => 'CHRISTMAS DAY']);
        Artisan::call('honeydrops:backfill');

        $translation = DevotionTranslation::create([
            'devotion_date' => '2026-12-25',
            'language_code' => 'ta',
            'read_verse' => 'Read: ஏசாயா 9:1-7',
            'title' => 'கிறிஸ்துமஸ்',
            'verse' => '',
            'source' => 'admin',
        ]);
        $translation->blocks()->create(['position' => 1, 'type' => 'paragraph', 'body' => 'தமிழ் பத்தி.']);

        $this->getJson('/api/v1/devotions?month=12&year=2026&language=ta')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.date', '2026-12-24')
            ->assertJsonPath('data.0.is_fallback', true)
            ->assertJsonPath('data.1.date', '2026-12-25')
            ->assertJsonPath('data.1.is_fallback', false)
            ->assertJsonPath('data.1.title', 'கிறிஸ்துமஸ்');

        $this->getJson('/api/v1/devotions?month=Dec&year=2026&language=en')
            ->assertOk()
            ->assertJsonPath('data.1.title', 'CHRISTMAS DAY');

        $this->getJson('/api/v1/devotions/calendar?year=2026&month=12&language=ta')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0', ['date' => '2026-12-24', 'native' => false, 'available' => true])
            ->assertJsonPath('data.1', ['date' => '2026-12-25', 'native' => true, 'available' => true]);

        $this->getJson('/api/v1/devotions?month=13&year=2026')->assertStatus(422);
    }

    public function test_editors_message_list_fallback_and_paragraphs(): void
    {
        $this->insertLegacyEditor('JUL2021', "Dearly Beloved,\r\n\r\nGreetings in Christ.\r\n\r\nBy grace we begin.");
        $this->insertLegacyEditor('OCT2021', 'From the Editor');

        $this->getJson('/api/v1/editors-message')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.month_year', 'JUL2021');

        $this->getJson('/api/v1/editors-message/JUL2021?language=hi')
            ->assertOk()
            ->assertJsonPath('data.language', 'en')
            ->assertJsonPath('data.is_fallback', true)
            ->assertJsonPath('data.paragraphs', ['Dearly Beloved,', 'Greetings in Christ.', 'By grace we begin.']);

        $this->getJson('/api/v1/editors-message/OCT2021')->assertNotFound();
        $this->getJson('/api/v1/editors-message/not-a-month')->assertNotFound();
    }

    public function test_downloads_are_listed_from_the_archive_disk(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('archival/EN/2026/EN-DEC-2026.pdf', '%PDF-1.4 sample');
        Storage::disk('local')->put('archival/TA/2026/TA-NOV-2026.pdf', '%PDF-1.4 sample');
        Storage::disk('local')->put('archival/EN/2015/EN-MAR-2015.pdf', '%PDF-1.4 sample');

        $this->getJson('/api/v1/downloads')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.language', 'en')
            ->assertJsonPath('data.0.month_name', 'December')
            ->assertJsonPath('data.0.url', '/api/v1/downloads/2026/12/en')
            ->assertJsonPath('meta.years', [2015, 2026]);

        $this->getJson('/api/v1/downloads?year=2026')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->getJson('/api/v1/downloads?year=2015&month=3&language=en')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.filename', 'EN-MAR-2015.pdf')
            ->assertJsonPath('data.0.url', '/api/v1/downloads/2015/3/en');

        $this->getJson('/api/v1/downloads?language=hi')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->getJson('/api/v1/downloads?month=13')->assertStatus(422);

        $response = $this->get('/api/v1/downloads/2026/12/en');
        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('content-disposition'));
        $this->assertStringContainsString('EN-DEC-2026.pdf', (string) $response->headers->get('content-disposition'));

        $this->get('/api/v1/downloads/2015/3/en')->assertOk();
        $this->getJson('/api/v1/downloads/2026/10/en')->assertNotFound();
    }
}
