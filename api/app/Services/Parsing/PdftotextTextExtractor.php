<?php

namespace App\Services\Parsing;

/**
 * Reads PDF text with the Poppler "pdftotext" command when it is installed.
 * It reads Tamil, Telugu and Hindi text better than the PHP parser.
 * Falls back to SmalotPdfTextExtractor when the command is missing or fails.
 */
class PdftotextTextExtractor implements PdfTextExtractor
{
    public function __construct(private SmalotPdfTextExtractor $fallback)
    {
    }

    public function extract(string $absolutePath): string
    {
        $binary = trim((string) config('honey.pdf.pdftotext_bin', 'pdftotext'));
        $text = $binary === '' ? null : $this->run($binary, $absolutePath);

        if ($text !== null && trim($text) !== '') {
            return $text;
        }

        return $this->fallback->extract($absolutePath);
    }

    private function run(string $binary, string $absolutePath): ?string
    {
        if (! function_exists('proc_open')) {
            return null;
        }

        $command = [$binary, '-enc', 'UTF-8', '-layout', $absolutePath, '-'];
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $pipes = [];
        $process = @proc_open($command, $descriptors, $pipes);

        if (! is_resource($process)) {
            return null;
        }

        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($process);

        return ($output === false || $code !== 0) ? null : $output;
    }
}
