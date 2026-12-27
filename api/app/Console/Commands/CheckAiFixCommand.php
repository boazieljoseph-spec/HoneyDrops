<?php

namespace App\Console\Commands;

use App\Services\Ai\TextFixer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Throwable;

class CheckAiFixCommand extends Command
{
    protected $signature = 'honey:ai-check
        {text? : Text to correct (default: a broken Tamil sample)}
        {--language=ta : Language code (ta, te, hi)}
        {--models : List the models that the configured key can use}';

    protected $description = 'Check the AI text fix settings: key, model and one sample correction.';

    public function handle(TextFixer $fixer): int
    {
        $base = rtrim((string) config('honey.ai.base_url'), '/');
        $key = (string) config('honey.ai.api_key');
        $model = (string) config('honey.ai.model');

        $this->line('AI fix enabled : '.(config('honey.ai.enabled') ? 'yes' : 'no'));
        $this->line('Base URL       : '.$base);
        $this->line('Model          : '.($model !== '' ? $model : '(empty)'));
        $this->line('API key        : '.($key !== '' ? 'set ('.strlen($key).' chars)' : 'missing'));

        if ($key === '') {
            $this->error('Set HONEY_AI_API_KEY in api/.env and run this again.');

            return self::FAILURE;
        }

        if ($this->option('models')) {
            $this->listModels($base, $key);
        }

        if (! $fixer->enabled()) {
            $this->error('The AI fix is off. Set HONEY_AI_FIX=true and HONEY_AI_MODEL in api/.env.');

            return self::FAILURE;
        }

        $text = (string) ($this->argument('text') ?? 'ேதவன் அன்பு. இேயசு இரட்சகர். க ற ஸ்துமஸ்.');
        $language = (string) $this->option('language');

        $this->newLine();
        $this->line('Before: '.$text);

        try {
            $result = $fixer->fix($text, $language);
        } catch (Throwable $e) {
            $this->error('The AI call failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->line('After : '.$result['text']);

        foreach ($result['warnings'] as $warning) {
            $this->warn($warning);
        }

        return $result['applied'] ? self::SUCCESS : self::FAILURE;
    }

    private function listModels(string $base, string $key): void
    {
        try {
            $response = Http::withToken($key)->acceptJson()->timeout(30)->get($base.'/models');
        } catch (Throwable $e) {
            $this->warn('Could not list models: '.$e->getMessage());

            return;
        }

        if (! $response->successful()) {
            $this->warn('Could not list models: HTTP '.$response->status());

            return;
        }

        $ids = array_filter(array_column((array) $response->json('data', []), 'id'));

        $this->line('Models for this key:');
        $this->line($ids === [] ? '(none returned)' : '  '.implode("\n  ", $ids));
    }
}
