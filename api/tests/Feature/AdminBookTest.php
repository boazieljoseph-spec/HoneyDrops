<?php

namespace Tests\Feature;

use App\Models\BookExtra;
use App\Models\DevotionTranslation;
use App\Models\EditorsMessageTranslation;
use App\Services\Books\BookPdfRenderer;
use App\Services\Translation\BookContentTranslator;
use App\Support\DateInput;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesLegacyContent;
use Tests\TestCase;

class FakeBookRenderer extends BookPdfRenderer
{
    public string $html = '';

    public function render(string $html, string $pdfPath): void
    {
        $this->html = $html;
        file_put_contents($pdfPath, "%PDF-1.4\n% fake monthly book\n%%EOF\n");
    }
}

class AdminBookTest extends TestCase
{
    use CreatesLegacyContent;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withHeader('Authorization', 'Bearer '.$this->adminLogin());
        $this->mock(BookContentTranslator::class, function ($mock) {
            $mock->shouldReceive('translate')->andReturnUsing(
                fn (string $text, string $target) => trim($text) === '' ? '' : "[{$target}] {$text}"
            );
        });
    }

    public function test_status_shows_ready_and_missing_input_for_each_language(): void
    {
        Storage::fake('local');

        $this->makeMonth('en', 2026, 12, true);
        $this->makeMonth('ta', 2026, 12, false, [12, 25]);

        $response = $this->getJson('/api/v1/admin/books/status?month=12&year=2026')
            ->assertOk()
            ->assertJsonPath('data.month_year', 'DEC2026')
            ->assertJsonPath('data.month_name', 'December')
            ->assertJsonPath('data.languages.0.code', 'en')
            ->assertJsonPath('data.languages.0.days_in_month', 31)
            ->assertJsonPath('data.languages.0.ready_days', 31)
            ->assertJsonPath('data.languages.0.missing_dates', [])
            ->assertJsonPath('data.languages.0.editors_message.exists', true)
            ->assertJsonPath('data.languages.0.complete', true)
            ->assertJsonPath('data.languages.0.generated', false)
            ->assertJsonPath('data.languages.1.code', 'ta')
            ->assertJsonPath('data.languages.1.ready_days', 29)
            ->assertJsonPath('data.languages.1.missing_dates', ['2026-12-12', '2026-12-25'])
            ->assertJsonPath('data.languages.1.editors_message.exists', false)
            ->assertJsonPath('data.languages.1.editors_message.auto_translate', true)
            ->assertJsonPath('data.languages.1.complete', false)
            ->assertJsonPath('data.languages.2.code', 'te')
            ->assertJsonPath('data.languages.2.ready_days', 0)
            ->assertJsonPath('data.languages.2.editors_message.auto_translate', true)
            ->assertJsonPath('data.languages.2.complete', false);

        $missing = implode(' ', $response->json('data.languages.1.missing'));
        $this->assertStringContainsString('2 of 31 devotions missing', $missing);
        $this->assertStringNotContainsString("Editor's desk", $missing);

        $this->getJson('/api/v1/admin/books/status?month=12&year=1999')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['year']);

        $this->withHeader('Authorization', 'Bearer not-a-token')
            ->getJson('/api/v1/admin/books/status?month=12&year=2026')
            ->assertUnauthorized();
    }

    public function test_english_status_accepts_legacy_rows(): void
    {
        Storage::fake('local');
        $days = CarbonImmutable::create(2026, 12, 1)->daysInMonth;

        for ($day = 1; $day <= $days; $day++) {
            $this->insertLegacyDevotion(sprintf('2026-12-%02d', $day));
        }

        $this->insertLegacyEditor('DEC2026', "Dear friends,\n\nLegacy editor letter.");

        $this->getJson('/api/v1/admin/books/status?month=12&year=2026')
            ->assertOk()
            ->assertJsonPath('data.languages.0.code', 'en')
            ->assertJsonPath('data.languages.0.ready_days', 31)
            ->assertJsonPath('data.languages.0.editors_message.exists', true)
            ->assertJsonPath('data.languages.0.complete', true);
    }

    public function test_generate_rejects_a_month_that_is_not_complete(): void
    {
        Storage::fake('local');
        $this->makeMonth('ta', 2026, 12, false, [24]);

        $response = $this->postJson('/api/v1/admin/books/generate', [
            'language' => 'ta',
            'month' => 12,
            'year' => 2026,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['book']);

        $message = (string) $response->json('errors.book.0');
        $this->assertStringContainsString('1 devotion day(s): 2026-12-24', $message);
        $this->assertStringContainsString("Editor's desk for DEC2026", $message);

        Storage::disk('local')->assertMissing('books/TA/2026/TA-DEC-2026.pdf');

        $this->postJson('/api/v1/admin/books/generate', [
            'language' => 'xx',
            'month' => 12,
            'year' => 2026,
        ])->assertStatus(422)->assertJsonValidationErrors(['language']);
    }

    public function test_generate_builds_the_language_book_and_serves_it_from_downloads(): void
    {
        Storage::fake('local');

        $renderer = new FakeBookRenderer();
        $this->app->instance(BookPdfRenderer::class, $renderer);

        $this->makeMonth('en', 2026, 12, true);
        $this->makeMonth('ta', 2026, 12, true);

        $response = $this->postJson('/api/v1/admin/books/generate', [
            'language' => 'ta',
            'month' => 12,
            'year' => 2026,
        ])
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $this->assertStringContainsString('TA-DEC-2026.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
        $this->assertSame('books/TA/2026/TA-DEC-2026.pdf', $response->headers->get('X-Book-Archive'));

        Storage::disk('local')->assertExists('books/TA/2026/TA-DEC-2026.pdf');
        Storage::disk('local')->assertMissing('archival/TA/2026/TA-DEC-2026.pdf');

        $html = $renderer->html;

        // Cover and paper details in Tamil, taken from the printed magazine.
        $this->assertStringContainsString('sheet--cover', $html);
        $this->assertStringContainsString('தெளிதேன் துளிகள்', $html);
        $this->assertStringContainsString('டிசம்பர் 2026', $html);
        $this->assertStringContainsString('DECEMBER 2026', $html);
        $this->assertStringContainsString('ta editor', $html);
        $this->assertStringContainsString('ta quote reference', $html);
        $this->assertStringContainsString('ta day 1', $html);
        $this->assertStringContainsString('ta day 31', $html);
        $this->assertStringContainsString('ஜெபம்', $html);
        $this->assertStringContainsString('எங்கள் முகவரி', $html);
        $this->assertStringContainsString('sheet--back', $html);
        $this->assertStringContainsString('honeydropsonline.com', $html);

        // The book uses the selected language only, not the other language's rows.
        $this->assertStringNotContainsString('en day 1', $html);
        $this->assertStringNotContainsString('en editor', $html);

        // Downloads now offers the generated book for this month.
        $this->getJson('/api/v1/downloads?language=ta&year=2026&month=12')
            ->assertOk()
            ->assertJsonPath('data.0.filename', 'TA-DEC-2026.pdf')
            ->assertJsonPath('data.0.generated', true);

        $download = $this->get('/api/v1/downloads/2026/12/ta')->assertOk();
        $this->assertStringStartsWith('%PDF', $download->streamedContent());

        // The status shows the generated book time.
        $this->getJson('/api/v1/admin/books/status?month=12&year=2026')
            ->assertOk()
            ->assertJsonPath('data.languages.1.code', 'ta')
            ->assertJsonPath('data.languages.1.generated', true);

        $this->assertNotNull(
            $this->getJson('/api/v1/admin/books/status?month=12&year=2026')->json('data.languages.1.generated_at')
        );
    }

    public function test_generated_book_replaces_imported_pdf_in_downloads_listing(): void
    {
        Storage::fake('local');
        $renderer = new FakeBookRenderer();
        $this->app->instance(BookPdfRenderer::class, $renderer);

        Storage::disk('local')->put('archival/TA/2026/TA-DEC-2026.pdf', "%PDF-1.4\n% imported\n%%EOF\n");
        $this->makeMonth('ta', 2026, 12, true);

        $this->getJson('/api/v1/downloads?language=ta&year=2026&month=12')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.filename', 'TA-DEC-2026.pdf')
            ->assertJsonPath('data.0.generated', false);

        $this->postJson('/api/v1/admin/books/generate', ['language' => 'ta', 'month' => 12, 'year' => 2026])->assertOk();

        // The imported archival PDF stays as it is.
        Storage::disk('local')->assertExists('archival/TA/2026/TA-DEC-2026.pdf');

        $this->getJson('/api/v1/downloads?language=ta&year=2026&month=12')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.generated', true);

        $download = $this->get('/api/v1/downloads/2026/12/ta')->assertOk();
        $this->assertStringContainsString('fake monthly book', $download->streamedContent());
    }

    public function test_generate_translates_english_editor_cover_and_last_page_when_language_has_none(): void
    {
        Storage::fake('local');
        $renderer = new FakeBookRenderer();
        $this->app->instance(BookPdfRenderer::class, $renderer);

        $this->makeMonth('en', 2026, 12, true);
        $this->makeMonth('ta', 2026, 12, false);
        BookExtra::create([
            'month_year' => 'DEC2026',
            'language_code' => 'en',
            'kind' => 'cover',
            'verse' => 'The Lord is my shepherd',
            'verse_reference' => 'Psalm 23:1',
        ]);
        BookExtra::create([
            'month_year' => 'DEC2026',
            'language_code' => 'en',
            'kind' => 'back',
            'title' => 'With love',
            'message' => 'God keeps you.',
            'verse' => 'Peace I leave with you',
            'verse_reference' => 'John 14:27',
        ]);

        $this->getJson('/api/v1/admin/books/status?month=12&year=2026')
            ->assertOk()
            ->assertJsonPath('data.languages.1.code', 'ta')
            ->assertJsonPath('data.languages.1.editors_message.exists', false)
            ->assertJsonPath('data.languages.1.editors_message.auto_translate', true)
            ->assertJsonPath('data.languages.1.extras.cover.exists', false)
            ->assertJsonPath('data.languages.1.extras.cover.auto_translate', true)
            ->assertJsonPath('data.languages.1.extras.back.auto_translate', true)
            ->assertJsonPath('data.languages.1.complete', true);

        $this->postJson('/api/v1/admin/books/generate', [
            'language' => 'ta',
            'month' => 12,
            'year' => 2026,
        ])->assertOk();

        $html = $renderer->html;
        $this->assertStringContainsString('[ta] en editor', $html);
        $this->assertStringContainsString('[ta] en quote', $html);
        $this->assertStringContainsString('[ta] en quote reference', $html);
        $this->assertStringContainsString('[ta] The Lord is my shepherd', $html);
        $this->assertStringContainsString('[ta] Psalm 23:1', $html);
        $this->assertStringContainsString('[ta] With love', $html);
        $this->assertStringContainsString('[ta] God keeps you.', $html);
        $this->assertStringContainsString('[ta] Peace I leave with you', $html);
    }

    public function test_cover_and_last_page_uploads_are_saved_and_embedded(): void
    {
        Storage::fake('local');
        $renderer = new FakeBookRenderer();
        $this->app->instance(BookPdfRenderer::class, $renderer);

        $this->makeMonth('ta', 2026, 12, true);
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9Wl2nWQAAAAASUVORK5CYII=');
        $cover = UploadedFile::fake()->createWithContent('cover.png', $png);

        $this->post('/api/v1/admin/books/extras', [
            'language' => 'ta',
            'month' => 12,
            'year' => 2026,
            'kind' => 'cover',
            'verse' => 'Tamil cover verse',
            'verse_reference' => 'John 3:16',
            'image' => $cover,
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.languages.1.extras.cover.exists', true)
            ->assertJsonPath('data.languages.1.extras.cover.has_image', true)
            ->assertJsonPath('data.languages.1.extras.cover.verse', 'Tamil cover verse');

        $this->assertCount(1, Storage::disk('local')->files('books/assets/TA/DEC2026'));

        $backJson = UploadedFile::fake()->createWithContent('back.json', (string) json_encode([
            'title' => 'Final word',
            'message' => 'Stay in grace.',
            'verse' => 'Grace be with you',
            'verse_reference' => '2 Thessalonians 3:18',
        ]));

        $this->post('/api/v1/admin/books/extras', [
            'language' => 'ta',
            'month' => 12,
            'year' => 2026,
            'kind' => 'back',
            'file' => $backJson,
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.languages.1.extras.back.exists', true)
            ->assertJsonPath('data.languages.1.extras.back.title', 'Final word')
            ->assertJsonPath('data.languages.1.extras.back.message', 'Stay in grace.');

        $this->postJson('/api/v1/admin/books/editor', [
            'language' => 'ta',
            'month' => 12,
            'year' => 2026,
            'title' => 'My choice',
            'quote' => 'Quote here',
            'quote_reference' => 'Ref 1:1',
            'content' => "Choice one.\n\nChoice two.",
        ])
            ->assertOk()
            ->assertJsonPath('data.languages.1.editors_message.exists', true)
            ->assertJsonPath('data.languages.1.editors_message.title', 'My choice');

        $this->postJson('/api/v1/admin/books/generate', [
            'language' => 'ta',
            'month' => 12,
            'year' => 2026,
        ])->assertOk();

        $html = $renderer->html;
        $this->assertStringContainsString('data:image/png;base64,', $html);
        $this->assertStringContainsString('art-photo', $html);
        $this->assertStringContainsString('Tamil cover verse', $html);
        $this->assertStringContainsString('Final word', $html);
        $this->assertStringContainsString('Stay in grace.', $html);
        $this->assertStringContainsString('back__message', $html);
        $this->assertStringContainsString('My choice', $html);
        $this->assertStringContainsString('Choice one.', $html);

        // Paragraphs are justified, while the center-aligned blocks stay centered.
        $this->assertStringContainsString('p { text-align: justify; text-justify: inter-word; }', $html);
        $this->assertStringContainsString('text-align: center;', $html);
        $this->assertStringContainsString('.sheet--blank', $html);
        $this->assertStringContainsString('var pad = (4 - (sheets.length % 4)) % 4;', $html);

        // Remove the cover image and keep the text.
        $this->post('/api/v1/admin/books/extras', [
            'language' => 'ta',
            'month' => 12,
            'year' => 2026,
            'kind' => 'cover',
            'verse' => 'Tamil cover verse',
            'verse_reference' => 'John 3:16',
            'remove_image' => '1',
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.languages.1.extras.cover.has_image', false)
            ->assertJsonPath('data.languages.1.extras.cover.verse', 'Tamil cover verse');

        $this->assertCount(0, Storage::disk('local')->files('books/assets/TA/DEC2026'));
    }

    public function test_themed_picture_changes_with_the_verse(): void
    {
        Storage::fake('local');
        $renderer = new FakeBookRenderer();
        $this->app->instance(BookPdfRenderer::class, $renderer);

        $this->makeMonth('en', 2026, 12, true);
        BookExtra::create([
            'month_year' => 'DEC2026',
            'language_code' => 'en',
            'kind' => 'cover',
            'verse' => 'The Lord is my shepherd, I shall not want',
            'verse_reference' => 'Psalm 23:1',
        ]);
        BookExtra::create([
            'month_year' => 'DEC2026',
            'language_code' => 'en',
            'kind' => 'back',
            'message' => 'Come to the water of life.',
        ]);

        $this->postJson('/api/v1/admin/books/generate', [
            'language' => 'en',
            'month' => 12,
            'year' => 2026,
        ])->assertOk();

        $html = $renderer->html;
        $this->assertStringContainsString('hdCoverShepherd', $html);
        $this->assertStringContainsString('hdBackWater', $html);
    }

    public function test_book_html_is_returned_for_browser_print_without_chrome(): void
    {
        Storage::fake('local');
        $this->makeMonth('ta', 2026, 12, true);

        $response = $this->postJson('/api/v1/admin/books/html', [
            'language' => 'ta',
            'month' => 12,
            'year' => 2026,
        ])
            ->assertOk()
            ->assertJsonPath('data.filename', 'TA-DEC-2026.pdf');

        $html = (string) $response->json('data.html');
        $this->assertStringContainsString('sheet--cover', $html);
        $this->assertStringContainsString('ta day 1', $html);
        $this->assertStringContainsString('ta day 31', $html);
        $this->assertStringNotContainsString('en day 1', $html);

        // Nothing is stored until the admin uploads the printed PDF.
        Storage::disk('local')->assertMissing('books/TA/2026/TA-DEC-2026.pdf');

        $this->postJson('/api/v1/admin/books/html', [
            'language' => 'te',
            'month' => 12,
            'year' => 2026,
        ])->assertStatus(422)->assertJsonValidationErrors(['book']);
    }

    public function test_uploaded_printed_pdf_is_saved_and_served_from_downloads(): void
    {
        Storage::fake('local');
        $this->makeMonth('ta', 2026, 12, true);

        $notPdf = UploadedFile::fake()->createWithContent('TA-DEC-2026.pdf', 'not a pdf');
        $this->post('/api/v1/admin/books/upload', [
            'language' => 'ta',
            'month' => 12,
            'year' => 2026,
            'file' => $notPdf,
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $pdf = UploadedFile::fake()->createWithContent('TA-DEC-2026.pdf', "%PDF-1.4\n% printed book\n%%EOF\n");
        $this->post('/api/v1/admin/books/upload', [
            'language' => 'ta',
            'month' => 12,
            'year' => 2026,
            'file' => $pdf,
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('message', 'TA-DEC-2026.pdf is saved. The Downloads page now offers this book.')
            ->assertJsonPath('data.languages.1.generated', true);

        Storage::disk('local')->assertExists('books/TA/2026/TA-DEC-2026.pdf');
        Storage::disk('local')->assertMissing('archival/TA/2026/TA-DEC-2026.pdf');

        $this->getJson('/api/v1/downloads?language=ta&year=2026&month=12')
            ->assertOk()
            ->assertJsonPath('data.0.filename', 'TA-DEC-2026.pdf')
            ->assertJsonPath('data.0.generated', true);

        $download = $this->get('/api/v1/downloads/2026/12/ta')->assertOk();
        $this->assertStringContainsString('printed book', $download->streamedContent());
    }

    /**
     * @param  array<int, int>  $skipDays
     */
    private function makeMonth(string $language, int $year, int $month, bool $withEditor, array $skipDays = []): void
    {
        $days = CarbonImmutable::create($year, $month, 1)->daysInMonth;

        for ($day = 1; $day <= $days; $day++) {
            if (in_array($day, $skipDays, true)) {
                continue;
            }

            $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
            $translation = DevotionTranslation::create([
                'devotion_date' => $date,
                'language_code' => $language,
                'read_verse' => 'Read: John 3:16',
                'title' => "{$language} day {$day}",
                'verse' => "\"{$language} verse\" — John 3:16",
                'source' => 'admin',
            ]);

            $translation->blocks()->create([
                'position' => 1,
                'type' => 'paragraph',
                'body' => "{$language} paragraph for {$date}.",
            ]);
            $translation->blocks()->create([
                'position' => 2,
                'type' => 'prayer',
                'body' => "{$language} prayer for {$date}.",
            ]);
        }

        if ($withEditor) {
            EditorsMessageTranslation::create([
                'month_year' => strtoupper(DateInput::monthAbbr($month)).$year,
                'language_code' => $language,
                'title' => "{$language} editor",
                'quote' => "{$language} quote",
                'quote_reference' => "{$language} quote reference",
                'content' => "Dear friends,\n\nFirst paragraph.\n\nSecond paragraph.",
                'source' => 'admin',
            ]);
        }
    }
}
