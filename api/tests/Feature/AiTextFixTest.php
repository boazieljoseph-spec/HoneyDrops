<?php

namespace Tests\Feature;

use App\Services\Ai\LlmTextFixer;
use App\Services\Parsing\PdfMagazineParser;
use App\Support\Text;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesLegacyContent;
use Tests\TestCase;

class AiTextFixTest extends TestCase
{
    use CreatesLegacyContent;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withHeader('Authorization', 'Bearer '.$this->adminLogin());
    }

    private function enableAi(): void
    {
        config([
            'honey.ai.enabled' => true,
            'honey.ai.api_key' => 'test-key',
            'honey.ai.model' => 'test-model',
            'honey.ai.base_url' => 'https://ai.example.test/api/v3',
            'honey.ai.timeout' => 30,
            'honey.ai.max_chars' => 6000,
            'honey.ai.pause_ms' => 0,
            'honey.ai.retry_wait' => 0,
        ]);
    }

    /**
     * Stand-in for the AI reply: fixes a few known broken Tamil words.
     */
    private function fixTamil(string $text): string
    {
        return str_replace(
            ['க ற ஸ்துமஸ்', 'க ற ஸ்து', 'இேயசு', 'மத்ேதயு', 'ெஜபம்', 'வாச க்க'],
            ['கிறிஸ்துமஸ்', 'கிறிஸ்து', 'இயேசு', 'மத்தேயு', 'ஜெபம்', 'வாசிக்க'],
            $text
        );
    }

    private function tamilPdf(): ?string
    {
        $path = storage_path('app/private/archival/TA/2026/TA-DEC-2026.pdf');

        return is_file($path) && function_exists('proc_open') ? $path : null;
    }

    public function test_tamil_pdf_text_is_fixed_with_ai_before_parsing(): void
    {
        if (($pdfPath = $this->tamilPdf()) === null) {
            $this->markTestSkipped('The Tamil monthly PDF or pdftotext is not available.');
        }

        Storage::fake('local');
        $this->enableAi();

        Http::fake(function (Request $request) {
            $chunk = (string) ($request['messages'][1]['content'] ?? '');

            return Http::response([
                'choices' => [['message' => ['content' => $this->fixTamil($chunk)]]],
            ]);
        });

        $file = new UploadedFile($pdfPath, 'TA-DEC-2026.pdf', 'application/pdf', null, true);

        $response = $this->post('/api/v1/admin/uploads', ['file' => $file, 'kind' => 'devotions'])
            ->assertCreated()
            ->assertJsonPath('data.language', 'ta')
            ->assertJsonPath('data.preview.ai_fixed', true)
            ->assertJsonPath('data.preview.devotions.0.date', '2026-12-01');

        $title = (string) $response->json('data.preview.devotions.0.title');
        $this->assertStringContainsString('இயேசு', $title);
        $this->assertStringContainsString('கிறிஸ்து', $title);
        $this->assertStringNotContainsString('இேயசு', $title);
        $this->assertCount(31, $response->json('data.preview.devotions'));

        $body = json_encode($response->json('data.preview.devotions'), JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('மத்தேயு 2:1', $body);
        $this->assertStringNotContainsString('மத்ேதயு', $body);

        $warnings = implode(' ', $response->json('data.preview.warnings'));
        $this->assertStringContainsString('AI text fix was applied', $warnings);
        $this->assertStringNotContainsString('have broken letters', $warnings);

        Http::assertSent(function (Request $request) {
            $system = (string) ($request['messages'][0]['content'] ?? '');

            return $request->url() === 'https://ai.example.test/api/v3/chat/completions'
                && $request->hasHeader('Authorization', 'Bearer test-key')
                && $request['model'] === 'test-model'
                && str_contains($system, 'Language: Tamil');
        });
    }

    public function test_a_rate_limit_reply_is_tried_again(): void
    {
        $this->enableAi();

        Http::fake([
            '*' => Http::sequence()
                ->push(['error' => ['message' => 'Quota exceeded']], 429)
                ->push(['choices' => [['message' => ['content' => "தேவன் அன்பு.\nஇயேசு இரட்சகர்."]]]]),
        ]);

        $fixer = new LlmTextFixer(new PdfMagazineParser(new Text()));
        $result = $fixer->fix("ேதவன் அன்பு.\nஇேயசு இரட்சகர்.", 'ta');

        $this->assertTrue($result['applied']);
        $this->assertSame("தேவன் அன்பு.\nஇயேசு இரட்சகர்.", $result['text']);
        Http::assertSentCount(2);
    }

    public function test_default_provider_is_the_gemini_free_endpoint(): void
    {
        $this->assertSame('https://generativelanguage.googleapis.com/v1beta/openai', config('honey.ai.base_url'));
        $this->assertSame('gemini-helium', config('honey.ai.model'));
    }

    public function test_ai_reply_with_code_fences_is_accepted_and_keeps_line_breaks(): void
    {
        $this->enableAi();

        Http::fake([
            '*' => Http::response([
                'choices' => [[
                    'message' => ['content' => "```\nதேவன் அன்பு.\nஇயேசு இரட்சகர்.\n```"],
                ]],
            ]),
        ]);

        $fixer = new LlmTextFixer(new PdfMagazineParser(new Text()));
        $result = $fixer->fix("ேதவன் அன்பு.\nஇேயசு இரட்சகர்.", 'ta');

        $this->assertTrue($result['applied']);
        $this->assertSame("தேவன் அன்பு.\nஇயேசு இரட்சகர்.", $result['text']);
        $this->assertStringContainsString('AI text fix was applied', implode(' ', $result['warnings']));

        Http::assertSentCount(1);
    }

    public function test_ai_reply_that_drops_content_is_rejected_and_the_original_is_kept(): void
    {
        $this->enableAi();

        Http::fake([
            '*' => Http::response([
                'choices' => [['message' => ['content' => 'சுருக்கம்']]],
            ]),
        ]);

        $original = "ேதவன் அன்பு.\nஇேயசு இரட்சகர்.\nஇந்த உலகத்தை படைத்தார்.";
        $fixer = new LlmTextFixer(new PdfMagazineParser(new Text()));
        $result = $fixer->fix($original, 'ta');

        $this->assertFalse($result['applied']);
        $this->assertSame($original, $result['text']);
        $this->assertStringContainsString('AI text fix did not work', implode(' ', $result['warnings']));
    }

    public function test_ai_fix_is_skipped_and_nothing_is_sent_without_a_key(): void
    {
        if (($pdfPath = $this->tamilPdf()) === null) {
            $this->markTestSkipped('The Tamil monthly PDF or pdftotext is not available.');
        }

        Storage::fake('local');
        config(['honey.ai.enabled' => false, 'honey.ai.api_key' => '', 'honey.ai.model' => '']);
        Http::fake();

        $file = new UploadedFile($pdfPath, 'TA-DEC-2026.pdf', 'application/pdf', null, true);

        $response = $this->post('/api/v1/admin/uploads', ['file' => $file, 'kind' => 'devotions'])
            ->assertCreated()
            ->assertJsonPath('data.preview.ai_fixed', false);

        $this->assertCount(31, $response->json('data.preview.devotions'));
        $warnings = implode(' ', $response->json('data.preview.warnings'));
        $this->assertStringContainsString('have broken letters', $warnings);
        Http::assertNothingSent();
    }

    public function test_ai_service_failure_keeps_the_extracted_text_and_adds_a_warning(): void
    {
        if (($pdfPath = $this->tamilPdf()) === null) {
            $this->markTestSkipped('The Tamil monthly PDF or pdftotext is not available.');
        }

        Storage::fake('local');
        $this->enableAi();

        Http::fake(function () {
            throw new ConnectionException('Connection timed out');
        });

        $file = new UploadedFile($pdfPath, 'TA-DEC-2026.pdf', 'application/pdf', null, true);

        $response = $this->post('/api/v1/admin/uploads', ['file' => $file, 'kind' => 'devotions'])
            ->assertCreated()
            ->assertJsonPath('data.preview.ai_fixed', false);

        $this->assertCount(31, $response->json('data.preview.devotions'));

        $warnings = implode(' ', $response->json('data.preview.warnings'));
        $this->assertStringContainsString('AI text fix did not work', $warnings);
        $this->assertStringContainsString('the AI service did not answer', $warnings);
    }

    public function test_telugu_garbage_text_is_not_sent_to_the_ai(): void
    {
        $pdfPath = storage_path('app/private/archival/TE/2026/TE-DEC-2026.pdf');

        if (! is_file($pdfPath) || ! function_exists('proc_open')) {
            $this->markTestSkipped('The Telugu monthly PDF or pdftotext is not available.');
        }

        Storage::fake('local');
        $this->enableAi();
        Http::fake();

        $file = new UploadedFile($pdfPath, 'TE-DEC-2026.pdf', 'application/pdf', null, true);
        $this->post('/api/v1/admin/uploads', ['file' => $file, 'kind' => 'devotions'])
            ->assertCreated()
            ->assertJsonPath('data.preview.ai_fixed', false);

        Http::assertNothingSent();
    }
}
