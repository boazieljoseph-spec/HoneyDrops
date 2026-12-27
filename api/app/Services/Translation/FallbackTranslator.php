<?php

namespace App\Services\Translation;

use RuntimeException;
use Throwable;

/**
 * Tries each hosted translation service in order. When one service fails or
 * reaches its daily limit, the next service translates the same text. When
 * every service fails, it throws one error that gives each service's reason.
 */
class FallbackTranslator implements TextTranslator
{
    /** @param array<string, TextTranslator> $providers */
    public function __construct(private array $providers)
    {
    }

    public function translateText(string $text, string $target): string
    {
        $errors = [];

        foreach ($this->providers as $name => $provider) {
            try {
                return $provider->translateText($text, $target);
            } catch (Throwable $error) {
                $errors[] = $name.': '.$error->getMessage();
            }
        }

        throw new RuntimeException('All translation services failed. '.implode(' ', $errors));
    }
}
