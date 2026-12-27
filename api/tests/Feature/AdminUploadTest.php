<?php

namespace Tests\Feature;

use App\Models\Upload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesLegacyContent;
use Tests\TestCase;

class AdminUploadTest extends TestCase
{
    use CreatesLegacyContent;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withHeader('Authorization', 'Bearer '.$this->adminLogin());
    }

    public function test_json_upload_preview_import_and_reimport(): void
    {
        Storage::fake('local');

        $document = [
            'language' => 'ta',
            'month' => 12,
            'year' => 2026,
            'devotions' => [
                [
                    'date' => '2026-12-29',
                    'read_verse' => 'Isaiah 43:19',
                    'title' => 'புதிய காரியம்',
                    'verse' => 'இதோ, நான் புதிய காரியங்களைச் செய்கிறேன்.',
                    'blocks' => [
                        ['type' => 'paragraph', 'body' => 'முதல் பத்தி.'],
                        ['type' => 'paragraph', 'body' => 'இரண்டாவது பத்தி.'],
                        ['type' => 'prayer', 'body' => 'கர்த்தாவே, வழிநடத்தும். ஆமென்.'],
                    ],
                ],
                [
                    'date' => '2026-12-30',
                    'read_verse' => 'Psalm 23:1',
                    'title' => 'கெட்டுப்போகாத ஆடுகள்',
                    'blocks' => [
                        ['type' => 'paragraph', 'body' => 'முதல் பத்தி.'],
                        ['type' => 'prayer', 'body' => 'ஆமென்.'],
                    ],
                ],
            ],
        ];

        $file = UploadedFile::fake()->createWithContent('TA-DEC-2026.json', json_encode($document, JSON_UNESCAPED_UNICODE));

        $uploadResponse = $this->post('/api/v1/admin/uploads', ['file' => $file, 'kind' => 'devotions'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'extracted')
            ->assertJsonPath('data.kind', 'devotions')
            ->assertJsonPath('data.language', 'ta')
            ->assertJsonPath('data.preview.devotions.0.date', '2026-12-29')
            ->assertJsonPath('data.preview.devotions.0.read_verse', 'Read: Isaiah 43:19')
            ->assertJsonCount(3, 'data.preview.devotions.0.blocks');

        $uploadId = $uploadResponse->json('data.id');
        $this->assertDatabaseHas('uploads', ['id' => $uploadId, 'status' => 'extracted', 'language_code' => 'ta', 'month' => 12, 'year' => 2026]);

        // The stored file path is private and relative.
        $upload = Upload::findOrFail($uploadId);
        $this->assertStringStartsWith('uploads/devotions/', $upload->path);
        $this->assertStringNotContainsString('http', $upload->path);
        Storage::disk('local')->assertExists($upload->path);

        // Import.
        $import = $this->postJson("/api/v1/admin/uploads/{$uploadId}/import")
            ->assertOk()
            ->assertJsonPath('imported.devotions', 2)
            ->assertJsonPath('imported.created', 2)
            ->assertJsonPath('imported.updated', 0)
            ->assertJsonPath('data.status', 'imported');

        $this->assertNotNull($import->json('data.imported_at'));
        $this->assertDatabaseCount('devotion_translations', 2);
        $this->assertDatabaseCount('devotion_blocks', 5);
        $this->assertDatabaseCount('daily_devotion', 0);

        $this->getJson('/api/v1/devotions/2026-12-29?language=ta')
            ->assertOk()
            ->assertJsonPath('data.title', 'புதிய காரியம்')
            ->assertJsonPath('data.is_fallback', false)
            ->assertJsonPath('data.available_languages', ['ta']);

        // English still falls back to the Tamil translation? No: English only falls back when it exists.
        $this->getJson('/api/v1/devotions/2026-12-29?language=en')->assertNotFound();

        // Re-import is idempotent: same dates, updated count, no duplicates.
        $this->postJson("/api/v1/admin/uploads/{$uploadId}/import")
            ->assertOk()
            ->assertJsonPath('imported.devotions', 2)
            ->assertJsonPath('imported.created', 0)
            ->assertJsonPath('imported.updated', 2);

        $this->assertDatabaseCount('devotion_translations', 2);
        $this->assertDatabaseCount('devotion_blocks', 5);

        // A changed JSON on a new upload replaces the content and bumps the cache version.
        $document['devotions'][0]['title'] = 'புதிய காரியம் (திருத்தம்)';
        $secondFile = UploadedFile::fake()->createWithContent('TA-DEC-2026-v2.json', json_encode($document, JSON_UNESCAPED_UNICODE));
        $secondId = $this->post('/api/v1/admin/uploads', ['file' => $secondFile, 'kind' => 'devotions'])
            ->assertCreated()->json('data.id');

        $this->postJson("/api/v1/admin/uploads/{$secondId}/import")
            ->assertOk()
            ->assertJsonPath('imported.created', 0)
            ->assertJsonPath('imported.updated', 2);

        $this->getJson('/api/v1/devotions/2026-12-29?language=ta')
            ->assertOk()
            ->assertJsonPath('data.title', 'புதிய காரியம் (திருத்தம்)');
    }

    public function test_legacy_daily_devotion_json_shape_is_accepted_and_mirrored(): void
    {
        Storage::fake('local');

        $legacyShape = [
            'DailyDevotion' => [
                [
                    'date' => '2026-12-28',
                    'read' => 'Read: Psalm 23:1',
                    'title' => 'THE LORD IS MY SHEPHERD',
                    'sub_title' => '"The Lord is my shepherd..." — Psalm 23:1',
                    'paragraph_1' => "Paragraph one.\n\nParagraph two.",
                    'paragraph_2' => 'Dear friends, apply this truth.',
                    'prayer' => 'Lord, lead me. Amen.',
                ],
            ],
        ];

        $file = UploadedFile::fake()->createWithContent('EN-DEC-2026.json', json_encode($legacyShape));

        $upload = $this->post('/api/v1/admin/uploads', ['file' => $file, 'kind' => 'devotions', 'language' => 'en'])
            ->assertCreated()
            ->assertJsonPath('data.language', 'en')
            ->assertJsonPath('data.preview.devotions.0.date', '2026-12-28')
            ->assertJsonCount(4, 'data.preview.devotions.0.blocks')
            ->assertJsonPath('data.preview.devotions.0.blocks.3.type', 'prayer');

        $this->postJson('/api/v1/admin/uploads/'.$upload->json('data.id').'/import')
            ->assertOk()
            ->assertJsonPath('imported.created', 1);

        $this->assertDatabaseHas('daily_devotion', [
            'date' => '2026-12-28',
            'month' => 'Dec',
            'title' => 'THE LORD IS MY SHEPHERD',
            'paragraph_1' => 'Paragraph one.',
            'paragraph_2' => "Paragraph two.\n\nDear friends, apply this truth.",
            'prayer' => 'Lord, lead me. Amen.',
        ]);

        $this->getJson('/api/v1/devotions/2026-12-28')
            ->assertOk()
            ->assertJsonPath('data.title', 'THE LORD IS MY SHEPHERD')
            ->assertJsonCount(4, 'data.blocks');
    }

    public function test_editors_message_json_upload_and_import(): void
    {
        Storage::fake('local');

        $document = [
            'language' => 'en',
            'month_year' => 'DEC2026',
            'title' => "From the Editor's Desk",
            'quote' => 'The Word became flesh and made His dwelling among us.',
            'quote_reference' => 'John 1:14',
            'content' => "Dearly beloved,\n\nGreetings in the matchless name of our Lord and Saviour Jesus Christ.\n\nWishing you a blessed Christmas.",
        ];

        $file = UploadedFile::fake()->createWithContent('editors-message-dec-2026.json', json_encode($document));

        $upload = $this->post('/api/v1/admin/uploads', ['file' => $file, 'kind' => 'editors_message'])
            ->assertCreated()
            ->assertJsonPath('data.preview.editors_message.month_year', 'DEC2026')
            ->assertJsonPath('data.preview.editors_message.language', 'en');

        $this->postJson('/api/v1/admin/uploads/'.$upload->json('data.id').'/import')
            ->assertOk()
            ->assertJsonPath('imported.editors_message.month_year', 'DEC2026')
            ->assertJsonPath('imported.editors_message.created', true);

        $this->assertDatabaseHas('editors_message', ['month_year' => 'DEC2026']);
        $this->assertDatabaseHas('editors_message_translations', ['month_year' => 'DEC2026', 'language_code' => 'en']);

        $this->getJson('/api/v1/editors-message/DEC2026')
            ->assertOk()
            ->assertJsonPath('data.quote', 'The Word became flesh and made His dwelling among us.')
            ->assertJsonPath('data.quote_reference', 'John 1:14')
            ->assertJsonCount(3, 'data.paragraphs');

        $this->getJson('/api/v1/editors-message')
            ->assertOk()
            ->assertJsonPath('data.0.month_year', 'DEC2026');
    }

    public function test_import_can_choose_dates_and_bad_uploads_are_rejected(): void
    {
        Storage::fake('local');

        $document = [
            'language' => 'hi',
            'devotions' => [
                ['date' => '2026-12-27', 'title' => 'शीर्षक एक', 'blocks' => [['type' => 'paragraph', 'body' => 'पाठ एक।']]],
                ['date' => '2026-12-28', 'title' => 'शीर्षक दो', 'blocks' => [['type' => 'paragraph', 'body' => 'पाठ दो।']]],
            ],
        ];

        $file = UploadedFile::fake()->createWithContent('HI-DEC-2026.json', json_encode($document, JSON_UNESCAPED_UNICODE));
        $uploadId = $this->post('/api/v1/admin/uploads', ['file' => $file, 'kind' => 'devotions'])
            ->assertCreated()->json('data.id');

        $this->postJson("/api/v1/admin/uploads/{$uploadId}/import", ['dates' => ['2026-12-27']])
            ->assertOk()
            ->assertJsonPath('imported.devotions', 1)
            ->assertJsonPath('imported.dates', ['2026-12-27']);

        $this->assertDatabaseHas('devotion_translations', ['devotion_date' => '2026-12-27', 'language_code' => 'hi']);
        $this->assertDatabaseMissing('devotion_translations', ['devotion_date' => '2026-12-28', 'language_code' => 'hi']);

        // Wrong file type.
        $text = UploadedFile::fake()->createWithContent('notes.txt', 'hello');
        $this->post('/api/v1/admin/uploads', ['file' => $text, 'kind' => 'devotions'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['file']);

        // Broken PDF: stored, extraction fails, useful message comes back.
        $broken = UploadedFile::fake()->createWithContent('broken.pdf', 'this is not a pdf');
        $this->post('/api/v1/admin/uploads', ['file' => $broken, 'kind' => 'devotions'])
            ->assertStatus(422)
            ->assertJsonPath('data.status', 'failed');

        // Unsupported kind.
        $json = UploadedFile::fake()->createWithContent('x.json', '{}');
        $this->post('/api/v1/admin/uploads', ['file' => $json, 'kind' => 'other'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['kind']);
    }

    public function test_json_without_any_content_is_reported_as_failed(): void
    {
        Storage::fake('local');

        $file = UploadedFile::fake()->createWithContent('empty.json', '{"language":"en"}');
        $this->post('/api/v1/admin/uploads', ['file' => $file, 'kind' => 'devotions'])
            ->assertStatus(422)
            ->assertJsonPath('data.status', 'failed');
    }

    public function test_real_monthly_pdf_is_extracted_and_imported(): void
    {
        $pdfPath = storage_path('app/private/archival/EN/2026/EN-DEC-2026.pdf');

        if (! is_file($pdfPath)) {
            $this->markTestSkipped('The sample monthly PDF is not present in storage.');
        }

        Storage::fake('local');

        $file = new UploadedFile($pdfPath, 'EN-DEC-2026.pdf', 'application/pdf', null, true);

        $response = $this->post('/api/v1/admin/uploads', ['file' => $file, 'kind' => 'devotions'])
            ->assertCreated()
            ->assertJsonPath('data.status', 'extracted')
            ->assertJsonPath('data.language', 'en')
            ->assertJsonPath('data.month', 12)
            ->assertJsonPath('data.year', 2026)
            ->assertJsonPath('data.preview.devotions.0.date', '2026-12-01')
            ->assertJsonPath('data.preview.devotions.0.read_verse', 'Read: Matthew 2:1–12')
            ->assertJsonPath('data.preview.devotions.0.title', 'GOD’S GREATEST GIFT TO THE WORLD: JESUS CHRIST')
            ->assertJsonPath('data.preview.devotions.0.blocks.0.type', 'paragraph');

        $devotions = $response->json('data.preview.devotions');
        $this->assertCount(31, $devotions);

        $first = $devotions[0];
        $this->assertStringContainsString('Matthew 2:11', $first['verse']);
        $lastBlock = end($first['blocks']);
        $this->assertSame('prayer', $lastBlock['type']);
        $this->assertStringContainsString('Amen.', $lastBlock['body']);
        $this->assertStringNotContainsString('Honey Drops for every soul', json_encode($devotions));

        $this->assertSame('DEC2026', $response->json('data.preview.editors_message.month_year'));

        $uploadId = $response->json('data.id');

        $this->postJson("/api/v1/admin/uploads/{$uploadId}/import", ['dates' => ['2026-12-01', '2026-12-02']])
            ->assertOk()
            ->assertJsonPath('imported.devotions', 2)
            ->assertJsonPath('imported.created', 2);

        $this->assertDatabaseHas('daily_devotion', ['date' => '2026-12-01', 'title' => 'GOD’S GREATEST GIFT TO THE WORLD: JESUS CHRIST']);
        $this->assertDatabaseHas('daily_devotion', ['date' => '2026-12-02', 'title' => 'ON WHOM / ON WHAT DO YOU DEPEND?']);

        $this->getJson('/api/v1/devotions/2026-12-01')
            ->assertOk()
            ->assertJsonPath('data.title', 'GOD’S GREATEST GIFT TO THE WORLD: JESUS CHRIST')
            ->assertJsonPath('data.blocks.1.type', 'paragraph')
            ->assertJsonPath('data.blocks.2.type', 'prayer');
    }

    public function test_real_tamil_monthly_pdf_keeps_its_language_and_updates_the_archive(): void
    {
        $pdfPath = storage_path('app/private/archival/TA/2026/TA-DEC-2026.pdf');

        if (! is_file($pdfPath) || ! function_exists('proc_open')) {
            $this->markTestSkipped('The Tamil monthly PDF or pdftotext is not available.');
        }

        Storage::fake('local');

        // The form language selects Tamil even when the file name has no language hint.
        $file = new UploadedFile($pdfPath, 'tamil-december.pdf', 'application/pdf', null, true);

        $response = $this->post('/api/v1/admin/uploads', [
            'file' => $file,
            'kind' => 'devotions',
            'language' => 'ta',
            'month' => 12,
            'year' => 2026,
        ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'extracted')
            ->assertJsonPath('data.language', 'ta')
            ->assertJsonPath('data.month', 12)
            ->assertJsonPath('data.year', 2026)
            ->assertJsonPath('data.preview.language', 'ta')
            ->assertJsonPath('data.preview.devotions.0.language', 'ta')
            ->assertJsonPath('data.preview.devotions.0.date', '2026-12-01')
            ->assertJsonPath('data.preview.archived_as', 'TA/2026/TA-DEC-2026.pdf')
            ->assertJsonPath('data.preview.devotions.0.blocks.0.type', 'paragraph');

        $devotions = $response->json('data.preview.devotions');
        $this->assertCount(31, $devotions);
        $lastBlock = end($devotions[0]['blocks']);
        $this->assertSame('prayer', $lastBlock['type']);

        // The PDF is saved to the Downloads archive under the selected language.
        Storage::disk('local')->assertExists('archival/TA/2026/TA-DEC-2026.pdf');

        $uploadId = $response->json('data.id');

        $this->postJson("/api/v1/admin/uploads/{$uploadId}/import", ['dates' => ['2026-12-01']])
            ->assertOk()
            ->assertJsonPath('imported.devotions', 1)
            ->assertJsonPath('imported.created', 1);

        $this->assertDatabaseHas('devotion_translations', ['devotion_date' => '2026-12-01', 'language_code' => 'ta']);
        $this->assertDatabaseMissing('devotion_translations', ['devotion_date' => '2026-12-01', 'language_code' => 'en']);

        $this->getJson('/api/v1/downloads?language=ta&year=2026&month=12')
            ->assertOk()
            ->assertJsonPath('data.0.filename', 'TA-DEC-2026.pdf');
    }

    public function test_real_telugu_pdf_reports_the_font_limit_clearly(): void
    {
        $pdfPath = storage_path('app/private/archival/TE/2026/TE-DEC-2026.pdf');

        if (! is_file($pdfPath) || ! function_exists('proc_open')) {
            $this->markTestSkipped('The Telugu monthly PDF or pdftotext is not available.');
        }

        Storage::fake('local');

        $file = new UploadedFile($pdfPath, 'TE-DEC-2026.pdf', 'application/pdf', null, true);

        $response = $this->post('/api/v1/admin/uploads', ['file' => $file, 'kind' => 'devotions'])
            ->assertCreated()
            ->assertJsonPath('data.language', 'te')
            ->assertJsonPath('data.preview.devotions', [])
            ->assertJsonPath('data.preview.archived_as', 'TE/2026/TE-DEC-2026.pdf');

        $warnings = implode(' ', $response->json('data.preview.warnings'));
        $this->assertStringContainsString('not readable as Telugu', $warnings);
        $this->assertStringContainsString('JSON file', $warnings);
    }

    public function test_uploads_are_listed_newest_first(): void
    {
        Storage::fake('local');

        $file = UploadedFile::fake()->createWithContent('EN-DEC-2026.json', json_encode([
            'language' => 'en',
            'devotions' => [['date' => '2026-12-26', 'title' => 'T', 'blocks' => [['type' => 'paragraph', 'body' => 'B']]]],
        ]));

        $this->post('/api/v1/admin/uploads', ['file' => $file, 'kind' => 'devotions'])->assertCreated();

        $this->getJson('/api/v1/admin/uploads')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'extracted')
            ->assertJsonMissingPath('data.0.preview');

        $this->getJson('/api/v1/admin/uploads?kind=editors_message')->assertOk()->assertJsonCount(0, 'data');
    }
}
