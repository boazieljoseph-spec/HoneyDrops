<?php

namespace App\Providers;

use App\Services\Ai\LlmTextFixer;
use App\Services\Ai\NullTextFixer;
use App\Services\Ai\TextFixer;
use App\Services\Content\ContentCache;
use App\Services\Parsing\PdftotextTextExtractor;
use App\Services\Parsing\PdfTextExtractor;
use App\Services\Translation\BhasiniTranslator;
use App\Services\Translation\FallbackTranslator;
use App\Services\Translation\GroqTranslator;
use App\Services\Translation\MyMemoryTranslator;
use App\Services\Translation\TextTranslator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ContentCache::class);
        $this->app->bind(PdfTextExtractor::class, PdftotextTextExtractor::class);
        $this->app->bind(TextTranslator::class, function (): TextTranslator {
            // Try free hosted providers in order; Groq is the final fallback.
            return new FallbackTranslator([
                'MyMemory Translator' => $this->app->make(MyMemoryTranslator::class),
                'Bhasini Translator' => $this->app->make(BhasiniTranslator::class),
                'Groq Translator' => $this->app->make(GroqTranslator::class),
            ]);
        });
        $this->app->bind(TextFixer::class, function (): TextFixer {
            $fixer = new LlmTextFixer($this->app->make(\App\Services\Parsing\PdfMagazineParser::class));

            return $fixer->enabled() ? $fixer : new NullTextFixer();
        });
    }

    public function boot(): void
    {
        // PDF upload, extraction (with AI text fix) and book generation can
        // take longer than the default 60 seconds. Give each HTTP request up
        // to 20 minutes (1200 seconds).
        // Never apply this in the console: `php artisan serve` and queue workers
        // are long-running processes and must not stop after 1200 seconds.
        if ($this->app->runningInConsole()) {
            return;
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(1200);
        }

        @ini_set('max_execution_time', '1200');
    }
}
