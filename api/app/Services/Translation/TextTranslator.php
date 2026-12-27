<?php

namespace App\Services\Translation;

/** One hosted translation service that translates English text into a language code. */
interface TextTranslator
{
    public function translateText(string $text, string $target): string;
}
