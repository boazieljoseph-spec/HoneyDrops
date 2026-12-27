<?php

namespace App\Services\Ai;

/**
 * Used when no AI provider is set up. The text stays as extracted.
 */
class NullTextFixer implements TextFixer
{
    public function enabled(): bool
    {
        return false;
    }

    public function fix(string $text, string $language): array
    {
        return ['text' => $text, 'applied' => false, 'warnings' => []];
    }
}
