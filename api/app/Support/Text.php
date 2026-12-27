<?php

namespace App\Support;

class Text
{
    /**
     * Common damage from the old database export (for example "â€“" for an en dash).
     * Only the new translation tables are repaired. The legacy table is never changed.
     */
    private const MOJIBAKE = [
        'â€“' => '–',
        'â€”' => '—',
        'â€™' => '’',
        'â€˜' => '‘',
        'â€œ' => '“',
        'â€ž' => '„',
        'Ã©' => 'é',
        'Ã¨' => 'è',
        'Ã¢' => 'â',
        'Ãª' => 'ê',
        'Ã´' => 'ô',
        'Ã§' => 'ç',
        'Ã ' => 'à',
        'Â ' => ' ',
    ];

    public function fixMojibake(string $value): string
    {
        return $value === '' ? '' : strtr($value, self::MOJIBAKE);
    }

    public function normalizeNewlines(string $value): string
    {
        return str_replace(["\r\n", "\r"], "\n", $value);
    }

    public function stripReadPrefix(string $value): string
    {
        return trim(preg_replace('/^\s*read\s*[:\-]\s*/iu', '', $value) ?? $value);
    }

    public function withReadPrefix(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        return preg_match('/^\s*read\s*[:\-]/iu', $value) ? $value : 'Read: '.$value;
    }

    /**
     * Split text into paragraphs on blank lines. Single line breaks stay inside a paragraph.
     *
     * @return array<int, string>
     */
    public function splitParagraphs(string $value): array
    {
        $value = trim($this->normalizeNewlines($value));

        if ($value === '') {
            return [];
        }

        $parts = preg_split('/\n\s*\n/u', $value) ?: [];

        return array_values(array_filter(
            array_map(fn (string $part) => trim($part), $parts),
            fn (string $part) => $part !== ''
        ));
    }

    public function collapseSpaces(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    public function wordCount(string $value): int
    {
        $parts = preg_split('/\s+/u', trim($value), -1, PREG_SPLIT_NO_EMPTY);

        return is_array($parts) ? count($parts) : 0;
    }

    /**
     * @param  array<int, array{type: string, body: string}>  $blocks
     */
    public function readingMinutes(array $blocks): int
    {
        $words = 0;

        foreach ($blocks as $block) {
            $words += $this->wordCount($block['body'] ?? '');
        }

        return max(1, (int) ceil($words / 200));
    }
}
