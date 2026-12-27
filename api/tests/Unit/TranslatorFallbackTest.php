<?php

namespace Tests\Unit;

use App\Services\Translation\BhasiniTranslator;
use App\Services\Translation\FallbackTranslator;
use App\Services\Translation\MyMemoryTranslator;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class TranslatorFallbackTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('honey.translator.email', '');
        config()->set('honey.translator.timeout', 5);
        config()->set('honey.translator.bhasini.api_key', '');
        config()->set('honey.translator.bhasini.timeout', 5);
        config()->set('honey.ai.enabled', false);
    }

    private function chain(): FallbackTranslator
    {
        return new FallbackTranslator([
            'MyMemory Translator' => new MyMemoryTranslator(),
            'Bhasini Translator' => new BhasiniTranslator(),
        ]);
    }

    public function test_bhasini_translates_when_mymemory_is_over_its_daily_limit(): void
    {
        Http::fake([
            'api.mymemory.translated.net/*' => Http::response([
                'responseStatus' => 429,
                'responseDetails' => 'MYMEMORY WARNING: YOU USED ALL AVAILABLE FREE TRANSLATIONS FOR TODAY.',
                'responseData' => ['translatedText' => 'MYMEMORY WARNING: YOU USED ALL AVAILABLE FREE TRANSLATIONS FOR TODAY.'],
            ], 429),
            'mcp.bhasini.com/*' => Http::response([
                'translation' => 'கர்த்தர் என் மேய்ப்பர்.',
                'source' => 'en',
                'target' => 'ta',
            ], 200),
        ]);

        $result = $this->chain()->translateText('The Lord is my shepherd.', 'ta');

        $this->assertSame('கர்த்தர் என் மேய்ப்பர்.', $result);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'mcp.bhasini.com/v1/translate')
            && $request['text'] === 'The Lord is my shepherd.'
            && $request['source'] === 'en'
            && $request['target'] === 'ta'
            && ! $request->hasHeader('Authorization'));
    }

    public function test_bhasini_sends_the_optional_key_and_splits_long_text(): void
    {
        config()->set('honey.translator.bhasini.api_key', 'test-key');
        Http::fake([
            'mcp.bhasini.com/*' => Http::response(['translation' => 'வணக்கம்'], 200),
        ]);

        $long = str_repeat('God loves you. ', 200);
        $result = (new BhasiniTranslator())->translateText($long, 'ta');

        $this->assertSame('வணக்கம் வணக்கம்', $result);

        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer test-key')
            && mb_strlen($request['text']) <= 1800);
    }

    public function test_error_lists_both_services_when_all_fail(): void
    {
        Http::fake([
            'api.mymemory.translated.net/*' => Http::response(['responseStatus' => 429, 'responseDetails' => 'daily limit'], 429),
            'mcp.bhasini.com/*' => Http::response(['error' => 'Too many requests'], 429),
        ]);

        try {
            $this->chain()->translateText('God loves you.', 'hi');
            $this->fail('Expected a RuntimeException.');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('MyMemory Translator', $error->getMessage());
            $this->assertStringContainsString('Bhasini Translator', $error->getMessage());
        }
    }
}
