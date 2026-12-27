<?php

namespace App\Services\Books;

use Illuminate\Support\Str;
use RuntimeException;

/**
 * Turns one HTML document into a PDF with headless Chrome or Edge.
 * Chrome is used because it draws Tamil, Telugu and Hindi correctly.
 */
class BookPdfRenderer
{
    public function render(string $html, string $pdfPath): void
    {
        if (! function_exists('proc_open')) {
            throw new RuntimeException('PDF book generation needs proc_open on this server.');
        }

        $browser = $this->browser();

        if ($browser === null) {
            $configured = trim((string) config('honey.books.browser_bin', ''));

            throw new RuntimeException($configured !== ''
                ? "The browser in HONEY_BROWSER_BIN was not found: {$configured}. Set it to chrome.exe, msedge.exe or the Linux browser path."
                : 'No Chrome or Edge browser was found for PDF book generation. Set HONEY_BROWSER_BIN to the browser path.');
        }

        $workDir = dirname($pdfPath);

        if (! is_dir($workDir) && ! @mkdir($workDir, 0775, true) && ! is_dir($workDir)) {
            throw new RuntimeException('The PDF book work folder could not be created.');
        }

        $token = Str::lower(Str::random(10));
        $htmlPath = $workDir.DIRECTORY_SEPARATOR."book-{$token}.html";
        $profileDir = $workDir.DIRECTORY_SEPARATOR."browser-{$token}";

        if (file_put_contents($htmlPath, $html) === false) {
            throw new RuntimeException('The PDF book page could not be written.');
        }

        @mkdir($profileDir, 0775, true);
        @unlink($pdfPath);

        $command = [
            $browser,
            '--headless=new',
            '--disable-gpu',
            '--no-sandbox',
            '--no-first-run',
            '--no-default-browser-check',
            '--disable-extensions',
            '--disable-background-networking',
            '--disable-sync',
            '--disable-translate',
            '--no-pdf-header-footer',
            '--user-data-dir='.$profileDir,
            '--print-to-pdf='.$pdfPath,
            '--virtual-time-budget=5000',
            $this->fileUrl($htmlPath),
        ];

        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $pipes = [];
        $process = @proc_open($command, $descriptors, $pipes);

        if (! is_resource($process)) {
            @unlink($htmlPath);
            $this->deleteDirectory($profileDir);

            throw new RuntimeException('The browser could not start for PDF book generation.');
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $code = proc_close($process);

        @unlink($htmlPath);
        $this->deleteDirectory($profileDir);

        $bytes = is_file($pdfPath) ? (string) file_get_contents($pdfPath) : '';

        if (strncmp($bytes, '%PDF', 4) !== 0) {
            $detail = trim((string) $stderr) !== '' ? trim((string) $stderr) : trim((string) $stdout);
            $message = 'The PDF book could not be generated.';

            if ($detail !== '') {
                $message .= ' Browser said: '.Str::limit($detail, 300);
            } elseif ($code !== 0) {
                $message .= " Browser exit code: {$code}.";
            }

            throw new RuntimeException($message);
        }
    }

    private function browser(): ?string
    {
        $candidates = [];
        $configured = trim((string) config('honey.books.browser_bin', ''));

        if ($configured !== '') {
            $candidates[] = $configured;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $programFiles = (string) getenv('ProgramFiles');
            $programFilesX86 = (string) getenv('ProgramFiles(x86)');
            $localAppData = (string) getenv('LOCALAPPDATA');

            foreach ([$programFiles, $programFilesX86, $localAppData] as $base) {
                if ($base === '') {
                    continue;
                }

                $candidates[] = $base.'\\Google\\Chrome\\Application\\chrome.exe';
                $candidates[] = $base.'\\Microsoft\\Edge\\Application\\msedge.exe';
            }
        } else {
            $candidates = array_merge($candidates, [
                'google-chrome',
                'google-chrome-stable',
                'chromium',
                'chromium-browser',
                'microsoft-edge',
                'msedge',
                'chrome',
            ]);
        }

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }

            if (! str_contains($candidate, '/') && ! str_contains($candidate, '\\')) {
                $found = $this->findOnPath($candidate);

                if ($found !== null) {
                    return $found;
                }
            }
        }

        return null;
    }

    private function findOnPath(string $name): ?string
    {
        $names = PHP_OS_FAMILY === 'Windows' ? [$name.'.exe', $name.'.cmd', $name] : [$name];

        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $dir) {
            $dir = trim($dir, " \"");

            if ($dir === '') {
                continue;
            }

            foreach ($names as $file) {
                $path = rtrim($dir, '\\/').DIRECTORY_SEPARATOR.$file;

                if (is_file($path)) {
                    return $path;
                }
            }
        }

        return null;
    }

    private function fileUrl(string $absolutePath): string
    {
        $path = str_replace('\\', '/', $absolutePath);
        $path = preg_replace_callback(
            '/[^A-Za-z0-9\-._~!$&\'()*+,;=:@\/]/',
            fn (array $match) => rawurlencode($match[0]),
            $path
        ) ?? $path;

        return 'file:///'.ltrim($path, '/');
    }

    private function deleteDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $items = @scandir($dir);

        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir.DIRECTORY_SEPARATOR.$item;

            if (is_dir($path) && ! is_link($path)) {
                $this->deleteDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($dir);
    }
}
