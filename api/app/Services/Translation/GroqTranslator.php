<?php

namespace App\Services\Translation;

use App\Services\Parsing\PdfMagazineParser;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Hosted, OpenAI-compatible translation fallback using the configured Groq free-tier key. */
class GroqTranslator implements TextTranslator
{
    private const LANGUAGES = [
        'ta' => 'Tamil (தமிழ்)',
        'te' => 'Telugu (తెలుగు)',
        'hi' => 'Hindi (हिन्दी)',
    ];

    public function __construct(private PdfMagazineParser $parser)
    {
    }

    public function translateText(string $text, string $target): string
    {
        $text = trim($text);
        $target = strtolower(trim($target));

        if ($text === '' || $target === 'en') {
            return $text;
        }
        if (! isset(self::LANGUAGES[$target])) {
            throw new RuntimeException('Groq Translator does not support this target language.');
        }

        $key = trim((string) config('honey.translator.groq.api_key', ''));
        $model = trim((string) config('honey.translator.groq.model', ''));
        if ($key === '' || $model === '') {
            throw new RuntimeException('Groq translation is not configured. Add GROQ_API_KEY to the API environment.');
        }

        $endpoint = rtrim((string) config('honey.translator.groq.endpoint'), '/').'/chat/completions';
        $language = self::LANGUAGES[$target];
        try {
            $response = Http::withToken($key)
                ->acceptJson()
                ->connectTimeout(5)
                ->timeout(max(10, (int) config('honey.translator.groq.timeout', 45)))
                ->post($endpoint, [
                    'model' => $model,
                    'temperature' => 0.1,
                    'max_tokens' => 6000,
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => "Translate the supplied Christian devotional text from English into {$language}. Preserve its meaning, Bible references, names, paragraph breaks, and prayer tone. Do not summarize or add commentary. Return only the translation.",
                        ],
                        ['role' => 'user', 'content' => $text],
                    ],
                ]);
        } catch (ConnectionException) {
            throw new RuntimeException('Groq Translator is not reachable right now.');
        }

        if (! $response->successful()) {
            $status = $response->status();
            if ($status === 429) {
                throw new RuntimeException('Groq is temporarily rate-limited. Please try again later.');
            }
            if (in_array($status, [401, 403], true)) {
                throw new RuntimeException('Groq rejected its API key. Check GROQ_API_KEY in the API environment.');
            }
            throw new RuntimeException('Groq could not complete the translation (HTTP '.$status.').');
        }

        $result = trim((string) $response->json('choices.0.message.content', ''));
        if (preg_match('/^```[a-zA-Z]*\s*\n(.*?)\n?```$/su', $result, $match) === 1) {
            $result = trim($match[1]);
        }
        if ($result === '' || $this->parser->scriptRatio($result, $target) < 0.2) {
            throw new RuntimeException('Groq returned an empty translation or text in the wrong script.');
        }

        return $result;
    }
}
