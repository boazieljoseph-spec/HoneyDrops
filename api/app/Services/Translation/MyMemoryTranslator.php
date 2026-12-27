<?php

namespace App\Services\Translation;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class MyMemoryTranslator implements TextTranslator
{
    public function translateText(string $text, string $target): string
    {
        $parts = $this->chunks($text);
        $translated = [];

        foreach ($parts as $part) {
            $query = ['q' => $part, 'langpair' => 'en|' . $target, 'mt' => 1];
            $email = trim((string) config('honey.translator.email'));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $query['de'] = $email;
            }

            try {
                $response = Http::acceptJson()
                    ->connectTimeout(5)
                    ->timeout((int) config('honey.translator.timeout', 30))
                    ->get('https://api.mymemory.translated.net/get', $query);
            } catch (\Illuminate\Http\Client\ConnectionException) {
                throw new RuntimeException('MyMemory Translator is not reachable right now. Please try again later.');
            }

            $payload = $response->json();
            $status = (int) data_get($payload, 'responseStatus', 0);
            $details = strtolower((string) data_get($payload, 'responseDetails', ''));
            if ($response->status() === 429 || $status === 429 || $status === 403
                || str_contains($details, 'available free translations')
                || str_contains($details, 'daily limit')) {
                throw new RuntimeException('MyMemory Translator has reached its free daily limit. Please try again tomorrow.');
            }
            if (! $response->successful() || $status !== 200) {
                throw new RuntimeException('MyMemory Translator could not complete the translation. Please try again later.');
            }

            $result = data_get($payload, 'responseData.translatedText');
            if (! is_string($result) || trim($result) === '') {
                throw new RuntimeException('MyMemory Translator returned an empty translation. Please try again.');
            }
            $translated[] = html_entity_decode($result, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return implode(' ', $translated);
    }

    /** Split into sentence-friendly chunks no larger than MyMemory's 500-byte input limit. */
    private function chunks(string $text): array
    {
        $sentences = preg_split('/(?<=[.!?।])\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [trim($text)];
        $chunks = [];
        $current = '';

        foreach ($sentences as $sentence) {
            $sentence = trim($sentence);
            if (strlen($sentence) > 480) {
                if ($current !== '') {
                    $chunks[] = $current;
                    $current = '';
                }
                foreach ($this->splitLongSentence($sentence) as $piece) {
                    $chunks[] = $piece;
                }
                continue;
            }

            $candidate = $current === '' ? $sentence : $current . ' ' . $sentence;
            if (strlen($candidate) > 480) {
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
            if (strlen($word) > 480) {
                if ($current !== '') {
                    $pieces[] = $current;
                    $current = '';
                }
                while (strlen($word) > 480) {
                    $piece = mb_strcut($word, 0, 480, 'UTF-8');
                    if ($piece === '') {
                        break;
                    }
                    $pieces[] = $piece;
                    $word = substr($word, strlen($piece));
                }
                if (trim($word) !== '') {
                    $current = $word;
                }
                continue;
            }

            if (strlen($current . $word) > 480 && $current !== '') {
                $pieces[] = $current;
                $current = ltrim($word);
            } else {
                $current .= $word;
            }
        }

        if (trim($current) !== '') {
            $pieces[] = trim($current);
        }

        return $pieces;
    }
}
