<?php

namespace App\Services\Translation;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Hosted translation by Bhasini (mcp.bhasini.com, AI4Bharat IndicTrans2) for
 * English to Tamil, Telugu, Hindi and the other Indian languages.
 *
 * It needs no API key for the free daily allowance (10,000 characters a day).
 * Set HONEY_BHASINI_API_KEY to use an account key instead.
 */
class BhasiniTranslator implements TextTranslator
{
    /** Free requests accept up to 2,000 characters. Keep a small margin. */
    private const MAX_CHARS = 1800;

    public function translateText(string $text, string $target): string
    {
        $text = trim($text);

        if ($text === '') {
            return '';
        }

        $translated = [];

        foreach ($this->chunks($text) as $part) {
            $translated[] = $this->translateChunk($part, $target);
        }

        return implode(' ', $translated);
    }

    private function translateChunk(string $text, string $target): string
    {
        $endpoint = (string) config('honey.translator.bhasini.endpoint', 'https://mcp.bhasini.com/v1/translate');
        $key = trim((string) config('honey.translator.bhasini.api_key', ''));

        try {
            $request = Http::acceptJson()
                ->asJson()
                ->connectTimeout(5)
                ->timeout(max(10, (int) config('honey.translator.bhasini.timeout', 45)));

            if ($key !== '') {
                $request = $request->withToken($key);
            }

            $response = $request->post($endpoint, [
                'text' => $text,
                'source' => 'en',
                'target' => $target,
            ]);
        } catch (ConnectionException) {
            throw new RuntimeException('Bhasini Translator is not reachable right now. Please try again later.');
        }

        $payload = $response->json();
        $details = strtolower(trim((string) (
            data_get($payload, 'error.message')
            ?? data_get($payload, 'error')
            ?? data_get($payload, 'message')
            ?? ''
        )));

        if (in_array($response->status(), [403, 429], true)
            || str_contains($details, 'limit')
            || str_contains($details, 'quota')
            || str_contains($details, 'too many')) {
            throw new RuntimeException('Bhasini Translator has reached its free daily limit. Please try again later.');
        }

        if (! $response->successful()) {
            throw new RuntimeException('Bhasini Translator could not complete the translation. Please try again later.');
        }

        $result = data_get($payload, 'translation');

        if (! is_string($result) || trim($result) === '') {
            throw new RuntimeException('Bhasini Translator returned an empty translation. Please try again.');
        }

        return html_entity_decode(trim($result), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /** Split into sentence-friendly chunks no larger than the free request limit. */
    private function chunks(string $text): array
    {
        $sentences = preg_split('/(?<=[.!?।])\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [$text];
        $chunks = [];
        $current = '';

        foreach ($sentences as $sentence) {
            $sentence = trim($sentence);

            if (mb_strlen($sentence) > self::MAX_CHARS) {
                if ($current !== '') {
                    $chunks[] = $current;
                    $current = '';
                }

                foreach ($this->splitLongSentence($sentence) as $piece) {
                    $chunks[] = $piece;
                }

                continue;
            }

            $candidate = $current === '' ? $sentence : $current.' '.$sentence;

            if (mb_strlen($candidate) > self::MAX_CHARS) {
                $chunks[] = $current;
                $current = $sentence;
            } else {
                $current = $candidate;
            }
        }

        if ($current !== '') {
            $chunks[] = $current;
        }

        return $chunks;
    }

    /** @return list<string> */
    private function splitLongSentence(string $sentence): array
    {
        $words = preg_split('/(\s+)/u', $sentence, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [$sentence];
        $pieces = [];
        $current = '';

        foreach ($words as $word) {
            if (mb_strlen($current.$word) > self::MAX_CHARS && $current !== '') {
                $pieces[] = trim($current);
                $current = ltrim($word);
            } else {
                $current .= $word;
            }

            while (mb_strlen($current) > self::MAX_CHARS) {
                $pieces[] = mb_substr($current, 0, self::MAX_CHARS);
                $current = ltrim(mb_substr($current, self::MAX_CHARS));
            }
        }

        if (trim($current) !== '') {
            $pieces[] = trim($current);
        }

        return $pieces;
    }
}
