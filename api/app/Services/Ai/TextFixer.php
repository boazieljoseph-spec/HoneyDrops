<?php

namespace App\Services\Ai;

/**
 * Fixes text that was extracted from a PDF with a wrong letter map.
 * For example, Tamil vowel signs that come before the consonant.
 */
interface TextFixer
{
    public function enabled(): bool;

    /**
     * @return array{text: string, applied: bool, warnings: array<int, string>}
     */
    public function fix(string $text, string $language): array;
}
