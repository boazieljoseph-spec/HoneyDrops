<?php

namespace App\Services\Parsing;

/**
 * Turns a PDF file into plain text. Bind another implementation in
 * AppServiceProvider to swap the PDF engine.
 */
interface PdfTextExtractor
{
    public function extract(string $absolutePath): string;
}
