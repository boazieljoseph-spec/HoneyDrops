<?php

namespace App\Services\Parsing;

use App\Exceptions\ParseException;
use Smalot\PdfParser\Parser;
use Throwable;

class SmalotPdfTextExtractor implements PdfTextExtractor
{
    public function extract(string $absolutePath): string
    {
        try {
            $document = (new Parser())->parseFile($absolutePath);
            $text = $document->getText();
        } catch (Throwable $e) {
            throw new ParseException('The PDF file could not be read: '.$e->getMessage());
        }

        if (trim($text) === '') {
            throw new ParseException('No text was found in this PDF. Scanned image PDFs are not supported. Upload a JSON file or use the admin form instead.');
        }

        return $text;
    }
}
