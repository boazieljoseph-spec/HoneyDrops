<?php

namespace App\Services\Translation;

use App\Services\Parsing\PdfMagazineParser;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Translates English book text (Editor's choice, cover verse, last page) into
 * another language. It uses the configured OpenAI-compatible AI service when
 * a key is set, and falls back to the hosted translation services (MyMemory,
 * then Bhasini when MyMemory is over its daily limit).
 */
class BookContentTranslator
{
    private const NAMES = [
        'ta' => 'Tamil (தமிழ்)',
        'te' => 'Telugu (తెలుగు)',
        'hi' => 'Hindi (हिन्दी)',
    ];

    public function __construct(
        private TextTranslator $hosted,
        private PdfMagazineParser $parser,
    ) {
    }

    public function translate(string $text, string $target): string
    {
        $text = trim($text);
        $target = strtolower(trim($target));

        if ($text === '' || $target === 'en' || $target === '') {
            return $text;
        }

        $ai = $this->withAi($text, $target);

        if ($ai !== null) {
            return $ai;
        }

        return $this->hosted->translateText($text, $target);
    }

    private function withAi(string $text, string $target): ?string
    {
        if (! (bool) config('honey.ai.enabled', false)) {
            return null;
        }

        $key = trim((string) config('honey.ai.api_key', ''));
        $model = trim((string) config('honey.ai.model', ''));

        if ($key === '' || $model === '' || ! isset(self::NAMES[$target])) {
            return null;
        }

        $base = rtrim((string) config('honey.ai.base_url', 'https://generativelanguage.googleapis.com/v1beta/openai'), '/');
        $url = str_ends_with($base, '/chat/completions') ? $base : $base.'/chat/completions';
        $name = self::NAMES[$target];

        try {
            $response = Http::withToken($key)
                ->acceptJson()
                ->timeout(min(90, max(15, (int) config('honey.ai.timeout', 120))))
                ->post($url, [
                    'model' => $model,
                    'temperature' => 0.2,
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => "You translate Christian devotional text from English into {$name}. Keep Bible references, names and punctuation. Keep the paragraph breaks. Return only the translation. No notes and no markdown.",
                        ],
                        ['role' => 'user', 'content' => $text],
                    ],
                ]);
        } catch (Throwable) {
            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $content = $response->json('choices.0.message.content');

        if (! is_string($content) || trim($content) === '') {
            return null;
        }

        $content = trim($content);

        if (preg_match('/^```[a-zA-Z]*\s*\n(.*?)\n?```$/su', $content, $match) === 1) {
            $content = trim($match[1]);
        }

        // Reject a reply that is not in the target script.
        if (in_array($target, ['ta', 'te', 'hi'], true) && $this->parser->scriptRatio($content, $target) < 0.2) {
            return null;
        }

        return $content;
    }
}
