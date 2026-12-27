<?php

namespace App\Services\Parsing;

use App\Exceptions\ParseException;
use App\Support\DateInput;
use App\Support\Text;

/**
 * Exact import format for all languages.
 *
 * Devotions:
 * {
 *   "language": "ta", "month": 12, "year": 2026,
 *   "devotions": [{
 *     "date": "2026-12-25",
 *     "read_verse": "Read: Isaiah 9:1-7",
 *     "title": "...", "verse": "...",
 *     "blocks": [{"type": "paragraph", "body": "..."}, {"type": "prayer", "body": "..."}]
 *   }]
 * }
 *
 * The old API shape {"DailyDevotion": [{date, read, title, sub_title,
 * paragraph_1, paragraph_2, prayer}]} is accepted too.
 *
 * Editor's message:
 * {"language": "en", "month_year": "DEC2026", "title": "...", "content": "..."}
 */
class JsonContentParser
{
    public function __construct(private Text $text)
    {
    }

    /**
     * @param  array{language?: ?string, month?: ?int, year?: ?int}  $context
     * @return array{language: ?string, month: ?int, year: ?int, devotions: array<int, array<string, mixed>>, editors_message: ?array<string, mixed>, warnings: array<int, string>}
     */
    public function parse(string $content, array $context = []): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content;
        $data = json_decode($content, true);

        if (! is_array($data)) {
            throw new ParseException('The JSON file is not valid: '.json_last_error_msg().'.');
        }

        $warnings = [];
        $language = $this->cleanLanguage($data['language'] ?? null) ?? $this->cleanLanguage($context['language'] ?? null);
        $month = DateInput::monthNumber($data['month'] ?? null) ?? ($context['month'] ?? null);
        $year = isset($data['year']) && is_numeric($data['year']) ? (int) $data['year'] : ($context['year'] ?? null);

        $devotionItems = null;

        if (isset($data['DailyDevotion']) && is_array($data['DailyDevotion'])) {
            $devotionItems = $data['DailyDevotion'];
        } elseif (isset($data['devotions']) && is_array($data['devotions'])) {
            $devotionItems = $data['devotions'];
        }

        $devotions = [];

        if (is_array($devotionItems)) {
            foreach ($devotionItems as $index => $item) {
                if (! is_array($item)) {
                    $warnings[] = 'Skipped item '.($index + 1).': it is not an object.';
                    continue;
                }

                $entry = $this->parseDevotion($item, $index + 1, $language, $warnings);

                if ($entry !== null) {
                    $devotions[] = $entry;
                }
            }
        }

        $editor = null;
        $editorCandidate = null;

        if (isset($data['editors_message']) && is_array($data['editors_message'])) {
            $editorCandidate = $data['editors_message'];
        } elseif (isset($data['EditorsDesk']) && is_array($data['EditorsDesk'])) {
            $editorCandidate = [
                'month_year' => $data['month_year'] ?? null,
                'language' => $language,
                'title' => $data['title'] ?? null,
                'content' => $data['EditorsDesk']['content'] ?? null,
            ];
        } elseif (isset($data['content']) && is_string($data['content']) && ! isset($data['devotions']) && ! isset($data['DailyDevotion'])) {
            $editorCandidate = $data;
        }

        if ($editorCandidate !== null) {
            $editor = $this->parseEditor($editorCandidate, $language, $month, $year);

            if ($editor === null) {
                $warnings[] = "The editor's message was skipped: month_year, language and content are required.";
            }
        }

        if ($devotions === [] && $editor === null && $editorCandidate === null && ! isset($data['devotions']) && ! isset($data['DailyDevotion'])) {
            throw new ParseException('The JSON file has no "devotions" list and no editors_message content.');
        }

        return [
            'language' => $language ?? ($devotions[0]['language'] ?? null),
            'month' => $month,
            'year' => $year,
            'devotions' => $devotions,
            'editors_message' => $editor,
            'warnings' => $warnings,
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<int, string>  $warnings
     * @return array<string, mixed>|null
     */
    private function parseDevotion(array $item, int $number, ?string $defaultLanguage, array &$warnings): ?array
    {
        $language = $this->cleanLanguage($item['language'] ?? null) ?? $defaultLanguage;

        if ($language === null) {
            $warnings[] = "Skipped item {$number}: the language code is missing. Add \"language\" in the file or choose it in the upload form.";

            return null;
        }

        $date = trim((string) ($item['date'] ?? ''));

        if (! DateInput::isValidDate($date)) {
            $warnings[] = "Skipped item {$number}: the date must use YYYY-MM-DD.";

            return null;
        }

        $title = trim((string) ($item['title'] ?? ''));

        if ($title === '') {
            $warnings[] = "Skipped {$date}: the title is missing.";

            return null;
        }

        $blocks = [];

        if (isset($item['blocks']) && is_array($item['blocks'])) {
            foreach ($item['blocks'] as $block) {
                if (! is_array($block)) {
                    continue;
                }

                $type = (string) ($block['type'] ?? 'paragraph');

                if (! in_array($type, ['paragraph', 'prayer', 'heading'], true)) {
                    $warnings[] = "Changed an unknown block type \"{$type}\" to paragraph on {$date}.";
                    $type = 'paragraph';
                }

                $body = trim($this->text->normalizeNewlines((string) ($block['body'] ?? '')));

                if ($body !== '') {
                    $blocks[] = ['type' => $type, 'body' => $body];
                }
            }
        } else {
            foreach (['paragraph_1', 'paragraph_2'] as $key) {
                foreach ($this->text->splitParagraphs((string) ($item[$key] ?? '')) as $paragraph) {
                    $blocks[] = ['type' => 'paragraph', 'body' => $paragraph];
                }
            }

            if (isset($item['paragraphs']) && is_array($item['paragraphs'])) {
                foreach ($item['paragraphs'] as $paragraph) {
                    $paragraph = trim((string) $paragraph);

                    if ($paragraph !== '') {
                        $blocks[] = ['type' => 'paragraph', 'body' => $paragraph];
                    }
                }
            }

            $prayer = trim($this->text->normalizeNewlines((string) ($item['prayer'] ?? '')));

            if ($prayer !== '') {
                $blocks[] = ['type' => 'prayer', 'body' => $prayer];
            }
        }

        if ($blocks === []) {
            $warnings[] = "Skipped {$date}: there are no non-empty blocks.";

            return null;
        }

        $read = (string) ($item['read_verse'] ?? $item['read'] ?? '');

        return [
            'language' => $language,
            'date' => $date,
            'read_verse' => $this->text->withReadPrefix($read),
            'title' => $title,
            'verse' => trim((string) ($item['verse'] ?? $item['sub_title'] ?? '')),
            'blocks' => $blocks,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    private function parseEditor(array $data, ?string $language, ?int $month, ?int $year): ?array
    {
        $lang = $this->cleanLanguage($data['language'] ?? null) ?? $language;
        $monthYear = is_string($data['month_year'] ?? null) ? DateInput::normalizeMonthYear($data['month_year']) : null;

        if ($monthYear === null && $month !== null && $year !== null) {
            $monthYear = strtoupper(DateInput::monthAbbr($month)).$year;
        }

        $content = trim($this->text->normalizeNewlines((string) ($data['content'] ?? '')));

        if ($lang === null || $monthYear === null || $content === '') {
            return null;
        }

        return [
            'month_year' => $monthYear,
            'language' => $lang,
            'title' => trim((string) ($data['title'] ?? '')),
            'quote' => trim((string) ($data['quote'] ?? '')),
            'quote_reference' => trim((string) ($data['quote_reference'] ?? '')),
            'content' => $content,
        ];
    }

    private function cleanLanguage(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = strtolower(trim($value));

        return preg_match('/^[a-z]{2,5}$/', $value) ? $value : null;
    }
}
