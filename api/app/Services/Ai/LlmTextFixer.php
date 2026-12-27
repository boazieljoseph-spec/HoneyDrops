<?php

namespace App\Services\Ai;

use App\Services\Parsing\PdfMagazineParser;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Sends extracted PDF text to an OpenAI-compatible chat API and asks the model
 * to repair broken letters, vowel sign order and split words.
 *
 * Works with the Google Gemini free tier (the default) and other compatible
 * endpoints. The text is sent in chunks so a full monthly magazine fits in
 * one call each. A chunk that fails a check stays as extracted and adds a
 * warning. A rate-limit reply (HTTP 429 or 503) is tried again after a wait.
 */
class LlmTextFixer implements TextFixer
{
    private const LANGUAGE_NAMES = [
        'en' => 'English',
        'ta' => 'Tamil (தமிழ்)',
        'te' => 'Telugu (తెలుగు)',
        'hi' => 'Hindi (हिन्दी)',
    ];

    private const HINTS = [
        'en' => <<<'TXT'
Correct obvious English OCR or extraction errors using nearby context. Preserve names, Bible references, dates, punctuation and the original meaning. Do not modernize wording or rewrite correct text.
TXT,
        'ta' => <<<'TXT'
Tamil vowel signs ெ ே ை must come right after the consonant they belong to:
"ேதவன்" -> "தேவன்", "ெசால்" -> "சொல்", "ைவத்தார்கள்" -> "வைத்தார்கள்", "இேயசு" -> "இயேசு".
Remove spaces that split a word: "க ற ஸ்துமஸ்" -> "கிறிஸ்துமஸ்", "வாச க்க" -> "வாசிக்க", "மத்ேதயு" -> "மத்தேயு".
Fix wrong letters with the nearest correct word in context: "ெஜபம்" -> "ஜெபம்", "அன்பானவர்கேள" -> "அன்பானவர்களே".
TXT,
        'te' => <<<'TXT'
Telugu vowel signs must come right after the consonant they belong to.
Remove spaces that split a word. Fix wrong letters with the nearest correct word in context:
"మంగళవారం, డిసెంబర్ 1", "చదవండి:", "ప్రార్థన:".
TXT,
        'hi' => <<<'TXT'
Fix wrong Devanagari letters with the nearest correct word in context:
"पढ़ंे" -> "पढ़ें", "प्राथगना" -> "प्रार्थना", "ददसंबर" -> "दिसंबर".
Remove spaces that split a word. Keep the matras (vowel signs) attached to their letters.
TXT,
    ];

    public function __construct(private PdfMagazineParser $parser)
    {
    }

    public function enabled(): bool
    {
        return (bool) config('honey.ai.enabled', false)
            && trim((string) config('honey.ai.api_key', '')) !== ''
            && trim((string) config('honey.ai.model', '')) !== '';
    }

    public function fix(string $text, string $language): array
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit(1200);
        }

        @ini_set('max_execution_time', '1200');

        if (! $this->enabled() || trim($text) === '') {
            return ['text' => $text, 'applied' => false, 'warnings' => []];
        }

        $language = strtolower(trim($language));
        $chunks = $this->chunks($text, max(1000, (int) config('honey.ai.max_chars', 6000)));
        $result = [];
        $warnings = [];
        $applied = 0;
        $failures = 0;
        $lastError = '';

        $pauseMs = max(0, (int) config('honey.ai.pause_ms', 4000));

        foreach ($chunks as $index => $chunk) {
            if (trim($chunk) === '') {
                $result[] = $chunk;
                continue;
            }

            if ($index > 0 && $pauseMs > 0) {
                usleep($pauseMs * 1000);
            }

            try {
                $fixed = $this->fixChunk($chunk, $language);
            } catch (Throwable $e) {
                $fixed = null;
                $lastError = $this->shortError($e);
            }

            if ($fixed === null || ! $this->looksLikeResult($chunk, $fixed, $language)) {
                $failures++;
                $result[] = $chunk;
                continue;
            }

            $applied++;
            $result[] = $fixed;
        }

        $fixedText = implode("\f", $result);
        $name = self::LANGUAGE_NAMES[$language] ?? $language;

        if ($failures > 0) {
            $detail = $lastError !== '' ? " ({$lastError})" : '';
            $warnings[] = "AI text fix did not work for some {$name} text{$detail}. That text stays as extracted. Check the preview before import.";
        }

        if ($applied > 0) {
            $warnings[] = "AI text fix was applied to the {$name} text. Check the preview before import.";
        }

        return ['text' => $fixedText, 'applied' => $applied > 0, 'warnings' => $warnings];
    }

    private function fixChunk(string $chunk, string $language): ?string
    {
        $base = rtrim((string) config('honey.ai.base_url', 'https://generativelanguage.googleapis.com/v1beta/openai'), '/');
        $url = str_ends_with($base, '/chat/completions') ? $base : $base.'/chat/completions';
        $attempts = 0;

        while (true) {
            $attempts++;
            $response = Http::withToken((string) config('honey.ai.api_key'))
                ->acceptJson()
                ->timeout(max(10, (int) config('honey.ai.timeout', 120)))
                ->post($url, [
                    'model' => (string) config('honey.ai.model'),
                    'temperature' => 0,
                    'messages' => [
                        ['role' => 'system', 'content' => $this->systemPrompt($language)],
                        ['role' => 'user', 'content' => $chunk],
                    ],
                ]);

            if ($response->successful() || $attempts >= 2 || ! in_array($response->status(), [429, 503], true)) {
                break;
            }

            // Respect the provider's retry hint when it fits the configured
            // limit. Retrying before a quota window resets only repeats 429s.
            $wait = $this->retryDelaySeconds($response)
                ?? max(0, (int) config('honey.ai.retry_wait', 2));
            $maxWait = max(0, (int) config('honey.ai.max_retry_wait', 60));

            if ($wait > $maxWait) {
                break;
            }

            if ($wait > 0) {
                sleep($wait);
            }
        }

        if (! $response->successful()) {
            $detail = $this->providerErrorDetail($response);
            throw new \RuntimeException('HTTP '.$response->status().($detail !== '' ? ': '.$detail : ''));
        }

        $content = $response->json('choices.0.message.content');

        if (! is_string($content) || trim($content) === '') {
            return null;
        }

        return $this->stripFences($content);
    }

    private function retryDelaySeconds(\Illuminate\Http\Client\Response $response): ?int
    {
        $header = trim((string) $response->header('Retry-After'));

        if ($header !== '') {
            if (is_numeric($header)) {
                return max(0, (int) ceil((float) $header));
            }

            $retryAt = strtotime($header);

            if ($retryAt !== false) {
                return max(0, $retryAt - time());
            }
        }

        $payload = $response->json();
        $delay = $this->findRetryDelay($payload);

        if ($delay !== null) {
            return $delay;
        }

        $message = (string) data_get($payload, 'error.message', '');

        if (preg_match('/retry(?:ing)?\\s+in\\s+(\\d+(?:\\.\\d+)?)\\s*(?:s|seconds?)/i', $message, $matches) === 1) {
            return max(0, (int) ceil((float) $matches[1]));
        }

        return null;
    }

    private function findRetryDelay(mixed $value): ?int
    {
        if (! is_array($value)) {
            return null;
        }

        foreach ($value as $key => $item) {
            if (in_array((string) $key, ['retryDelay', 'retry_delay'], true)
                && is_string($item)
                && preg_match('/^(\\d+(?:\\.\\d+)?)s$/', trim($item), $matches) === 1) {
                return max(0, (int) ceil((float) $matches[1]));
            }

            $nested = $this->findRetryDelay($item);

            if ($nested !== null) {
                return $nested;
            }
        }

        return null;
    }

    private function providerErrorDetail(\Illuminate\Http\Client\Response $response): string
    {
        $payload = $response->json();
        $message = trim((string) data_get($payload, 'error.message', ''));

        if ($message === '') {
            return trim((string) data_get($payload, 'error.status', ''));
        }

        // Surface the provider's quota/rate-limit reason in the admin preview
        // and CLI diagnostic, while stripping links, control chars and keys.
        return $this->sanitizeDiagnostic($message);
    }

    private function sanitizeDiagnostic(string $message): string
    {
        $message = strip_tags($message);
        $message = preg_replace('/https?:\/\/\S+/i', '[link]', $message) ?? $message;
        $message = preg_replace('/\bAIza[0-9A-Za-z_-]{20,}\b/', '[redacted]', $message) ?? $message;
        $message = preg_replace('/[\r\n\t]+/', ' ', $message) ?? $message;
        $message = preg_replace('/\s{2,}/', ' ', $message) ?? $message;

        return trim($message);
    }

    private function systemPrompt(string $language): string
    {
        $name = self::LANGUAGE_NAMES[$language] ?? $language;
        $hints = self::HINTS[$language] ?? 'Fix wrong letters with the nearest correct word in context.';

        return <<<PROMPT
You repair text that was extracted from a PDF. The PDF uses a font with a wrong letter map, so some letters, vowel signs and spaces are in the wrong place.
Language: {$name}.

{$hints}

Rules:
1. Correct the text only. Do not translate. Do not add or remove words, sentences or content.
2. Keep the same lines and line breaks. Keep numbers, dates, Bible references and punctuation.
3. Keep the line "Weekday, Month DD" headings as they are, but spell the weekday and month name correctly.
4. If a part is already correct, keep it unchanged.
5. Return only the corrected text. No notes, no quotes, no markdown.
PROMPT;
    }

    /**
     * Splits the text at page breaks into chunks no larger than $maxChars.
     * Large pages are split again at line breaks. Chunks are joined again
     * with form feed, so page breaks survive the trip.
     *
     * @return array<int, string>
     */
    private function chunks(string $text, int $maxChars): array
    {
        $chunks = [];
        $current = '';

        foreach (explode("\f", $text) as $page) {
            $candidate = $current === '' ? $page : $current."\f".$page;

            if (mb_strlen($candidate) <= $maxChars) {
                $current = $candidate;
                continue;
            }

            if ($current !== '') {
                $chunks[] = $current;
                $current = '';
            }

            if (mb_strlen($page) <= $maxChars) {
                $current = $page;
                continue;
            }

            foreach ($this->splitPage($page, $maxChars) as $part) {
                $chunks[] = $part;
            }
        }

        if ($current !== '') {
            $chunks[] = $current;
        }

        return $chunks;
    }

    /**
     * @return array<int, string>
     */
    private function splitPage(string $page, int $maxChars): array
    {
        $parts = [];
        $current = '';

        foreach (explode("\n", $page) as $line) {
            $candidate = $current === '' ? $line : $current."\n".$line;

            if (mb_strlen($candidate) > $maxChars && $current !== '') {
                $parts[] = $current;
                $current = $line;
                continue;
            }

            $current = $candidate;
        }

        if ($current !== '') {
            $parts[] = $current;
        }

        return $parts;
    }

    private function stripFences(string $content): string
    {
        $content = trim($content);

        if (preg_match('/^```[a-zA-Z]*\s*\n(.*?)\n?```$/su', $content, $m) === 1) {
            $content = trim($m[1]);
        }

        return $content;
    }

    /**
     * Rejects a reply that is empty, much shorter or longer than the input,
     * or no longer in the expected script.
     */
    private function looksLikeResult(string $input, string $output, string $language): bool
    {
        $inLetters = preg_match_all('/\p{L}/u', $input);
        $outLetters = preg_match_all('/\p{L}/u', $output);

        if ($inLetters === 0 || $outLetters < $inLetters * 0.6 || $outLetters > $inLetters * 1.6) {
            return false;
        }

        $outLines = substr_count($output, "\n");
        $inLines = substr_count($input, "\n");

        if ($inLines > 2 && $outLines < $inLines * 0.7) {
            return false;
        }

        return $this->parser->scriptRatio($output, $language) >= 0.2;
    }

    private function shortError(Throwable $e): string
    {
        if ($e instanceof ConnectionException) {
            $detail = $this->sanitizeDiagnostic($e->getMessage());

            return $detail !== '' ? 'connection failure: '.$detail : 'the AI service did not answer';
        }

        $message = trim($e->getMessage());

        return mb_strlen($message) > 320 ? mb_substr($message, 0, 320).'…' : $message;
    }
}
