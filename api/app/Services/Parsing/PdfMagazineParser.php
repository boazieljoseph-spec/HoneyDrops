<?php

namespace App\Services\Parsing;

use App\Support\DateInput;
use App\Support\Text;

/**
 * Reads the monthly magazine layouts:
 *
 *   English:  Tuesday, December 01   Read: Matthew 2:1–12
 *   Tamil:    செவ்வாய், டிசம்பர் 01     வாசிக்க: மத்தேயு 2:1–12
 *   Telugu:   మంగళవారం, డిసెంబర్ 1     చదవండి: మత్తయి 2:1–12
 *   Hindi:    मंगलवार, 1 दिसम्बर        पढ़ें: यूहन्ना 3:16-18
 *
 * Then a title, a verse line, body paragraphs and a prayer section.
 *
 * Text extraction is best effort. Check the preview before import. Some PDFs
 * use custom fonts, so the letters can be wrong even when the layout is read.
 */
class PdfMagazineParser
{
    private const WEEKDAYS = 'Monday|Tuesday|Wednesday|Thursday|Friday|Saturday|Sunday';

    /**
     * Layout details for each supported language.
     *
     * @var array<string, array{name: string, script: string, order: string, example: string, months: array<string, int>}>
     */
    private const PROFILES = [
        'ta' => [
            'name' => 'Tamil',
            'script' => 'Tamil',
            'order' => 'month_day',
            'example' => 'செவ்வாய், டிசம்பர் 01',
            'months' => [
                'ஜனவரி' => 1, 'பிப்ரவரி' => 2, 'மார்ச்' => 3, 'ஏப்ரல்' => 4,
                'மே' => 5, 'ஜூன்' => 6, 'ஜூலை' => 7, 'ஆகஸ்ட்' => 8,
                'செப்டம்பர்' => 9, 'அக்டோபர்' => 10, 'நவம்பர்' => 11, 'டிசம்பர்' => 12,
            ],
        ],
        'te' => [
            'name' => 'Telugu',
            'script' => 'Telugu',
            'order' => 'month_day',
            'example' => 'మంగళవారం, డిసెంబర్ 1',
            'months' => [
                'జనవరి' => 1, 'ఫిబ్రవరి' => 2, 'మార్చి' => 3, 'ఏప్రిల్' => 4,
                'మే' => 5, 'జూన్' => 6, 'జులై' => 7, 'ఆగస్టు' => 8,
                'సెప్టెంబర్' => 9, 'అక్టోబర్' => 10, 'నవంబర్' => 11, 'డిసెంబర్' => 12,
            ],
        ],
        'hi' => [
            'name' => 'Hindi',
            'script' => 'Devanagari',
            'order' => 'day_month',
            'example' => 'मंगलवार, 1 दिसम्बर',
            'months' => [
                'जनवरी' => 1, 'फरवरी' => 2, 'मार्च' => 3, 'अप्रैल' => 4,
                'मई' => 5, 'जून' => 6, 'जुलाई' => 7, 'अगस्त' => 8,
                'सितंबर' => 9, 'अक्टूबर' => 10, 'नवंबर' => 11, 'दिसंबर' => 12,
            ],
        ],
    ];

    /**
     * Labels used before the Bible reading and the prayer.
     *
     * @var array<string, array{read: string, prayer: string}>
     */
    private const LABELS = [
        'en' => ['read' => 'Read', 'prayer' => 'PRAYER|Prayer'],
        'ta' => ['read' => 'வாச', 'prayer' => 'ெஜபம்|ஜெபம்|ேஜபம்|பிரார்த்தனை|பிராத்தனை'],
        'te' => ['read' => 'చదవ|పఠన|చదువ', 'prayer' => 'ప్రార్థన|ప్రార్ధన|ప్రార్థన'],
        'hi' => ['read' => 'पढ', 'prayer' => 'प्रार्थना|प्राथगना|प्राथना|प्रार्थन'],
    ];

    public function __construct(private Text $text)
    {
    }

    /**
     * @param  array{language?: ?string, month?: ?int, year?: ?int, ai_fixed?: bool}  $context
     * @return array{devotions: array<int, array<string, mixed>>, editors_message: ?array<string, mixed>, warnings: array<int, string>}
     */
    public function parse(string $rawText, array $context = []): array
    {
        $warnings = [];
        $language = $this->language($context['language'] ?? null);
        $clean = $this->clean($rawText);
        $starts = $this->findStarts($clean, $language);
        $contextMonth = isset($context['month']) && (int) $context['month'] >= 1 && (int) $context['month'] <= 12
            ? (int) $context['month']
            : null;
        $contextYear = isset($context['year']) && (int) $context['year'] > 0 ? (int) $context['year'] : null;

        $devotions = [];
        $year = $contextYear;
        $yearWarned = false;
        $monthWarned = false;
        $seen = [];

        foreach ($starts as $index => $start) {
            $day = (int) $start['day'];
            $month = $this->monthNumber($start['monthName'], $language) ?? $contextMonth;

            if ($month === null) {
                $month = (int) now()->month;

                if (! $monthWarned) {
                    $warnings[] = "The month was not found in the file name or form. Used month {$month}. Check every date in the preview.";
                    $monthWarned = true;
                }
            }

            if ($year === null) {
                $year = (int) now()->year;

                if (! $yearWarned) {
                    $warnings[] = "The year was not found in the file name or form. Used {$year}. Check every date in the preview.";
                    $yearWarned = true;
                }
            }

            if (! checkdate($month, $day, $year)) {
                $warnings[] = "Skipped an invalid date: {$start['monthName']} {$day}, {$year}.";
                continue;
            }

            $date = sprintf('%04d-%02d-%02d', $year, $month, $day);
            $nextOffset = $starts[$index + 1]['offset'] ?? strlen($clean);
            $contentStart = $start['offset'] + $start['length'];
            $segment = substr($clean, $contentStart, max(0, $nextOffset - $contentStart));
            $read = $start['read'];

            if ($read === '' && $language !== 'en') {
                $segment = $this->consumeReadLine($segment, $language, $read);
            }

            $entry = $this->parseSegment($segment, $date, $read, $language, $warnings);

            if ($entry === null) {
                continue;
            }

            if (isset($seen[$date])) {
                $warnings[] = "The date {$date} appears more than once. The later entry replaces the earlier one.";
            }

            $seen[$date] = true;
            $devotions[$date] = $entry;
        }

        ksort($devotions);

        $editors = null;
        $editorRaw = $this->extractEditorsRaw($clean, $starts);

        if ($editorRaw !== null) {
            $monthYear = $this->monthYearFor(array_values($devotions), ['month' => $contextMonth, 'year' => $contextYear]);

            $editors = [
                'month_year' => $monthYear,
                'language' => $language,
                'title' => "From the Editor's Desk",
                'quote' => null,
                'quote_reference' => null,
                'content' => $this->normalizeBlock($editorRaw),
            ];
        }

        if ($starts === []) {
            if ($language === 'en') {
                $warnings[] = 'No devotion headings were found. PDF import supports English monthlies in the "Weekday, Month DD  Read: ..." layout. Use a JSON file for other layouts or languages.';
            } else {
                $profile = self::PROFILES[$language];
                $name = $profile['name'];

                if ($this->scriptRatio($clean, $language) < 0.2) {
                    $warnings[] = "The text in this PDF is not readable as {$name}. The PDF uses a font encoding that cannot be extracted. Use a JSON file or the admin form to add {$name} content.";
                } else {
                    $warnings[] = "No devotion date headings were found in the {$name} text. Expected a line like \"{$profile['example']}\". Check the preview text, or use a JSON file.";
                }
            }
        } else {
            if ($language !== 'en' && empty($context['ai_fixed'])) {
                $name = self::PROFILES[$language]['name'];
                $warnings[] = "PDF text in {$name} can have broken letters when the PDF uses a custom font. Check the preview before import. A JSON file gives the exact text.";
            }

            $warnings[] = 'PDF text was extracted automatically. Check the preview before import.';
        }

        return [
            'devotions' => array_values($devotions),
            'editors_message' => $editors,
            'warnings' => $warnings,
        ];
    }

    private function language(?string $code): string
    {
        $code = strtolower(trim((string) $code));

        if ($code === 'en' || isset(self::PROFILES[$code])) {
            return $code;
        }

        return 'en';
    }

    private function monthNumber(string $name, string $language): ?int
    {
        $name = trim($name);

        if ($name === '') {
            return null;
        }

        if (isset(self::PROFILES[$language]['months'][$name])) {
            return self::PROFILES[$language]['months'][$name];
        }

        // Broken glyphs in a custom font: accept a close start of the month name.
        if (isset(self::PROFILES[$language]['months'])) {
            foreach (self::PROFILES[$language]['months'] as $monthName => $number) {
                $head = mb_substr($monthName, 0, 3);

                if ($head !== '' && str_starts_with($name, $head)) {
                    return $number;
                }
            }
        }

        return DateInput::monthNumber($name);
    }

    private function clean(string $raw): string
    {
        $raw = str_replace("\f", "\n", $this->text->normalizeNewlines($raw));
        $keep = [];

        foreach (explode("\n", $raw) as $line) {
            $trimmed = trim($line);

            // Page headers and footers: "Honey Drops for every soul  December 20261"
            if (preg_match('/^Honey Drops for every soul\b/iu', $trimmed)) {
                continue;
            }

            // Layout mode footers: "Honey Drops for every soul  3  December 2026"
            if (preg_match('/^\S.*?\s{2,}\d{1,3}\s{2,}.*\b(?:19|20)\d{2}\s*$/u', $trimmed)) {
                continue;
            }

            if (preg_match('/^\.{3,}\s*Contd\b/iu', $trimmed)) {
                continue;
            }

            if (preg_match('/^Published by\s*:/iu', $trimmed)) {
                continue;
            }

            $keep[] = $line;
        }

        return preg_replace('/\n{3,}/u', "\n\n", implode("\n", $keep)) ?? '';
    }

    /**
     * @return array<int, array{offset: int, length: int, monthName: string, day: int, read: string}>
     */
    private function findStarts(string $clean, string $language): array
    {
        if ($language === 'en') {
            $pattern = '/(?:^|\n)((?:'.self::WEEKDAYS.')\s*,\s*([A-Z][a-z]+)\s+(\d{1,2})\s*\t?\s*Read\s*:\s*([^\n]+))/u';

            if (preg_match_all($pattern, $clean, $matches, PREG_OFFSET_CAPTURE) < 1) {
                return [];
            }

            $starts = [];

            foreach ($matches[0] as $index => $match) {
                $starts[] = [
                    'offset' => (int) $match[1],
                    'length' => strlen($match[0]),
                    'monthName' => $matches[2][$index][0],
                    'day' => (int) $matches[3][$index][0],
                    'read' => trim($matches[4][$index][0]),
                ];
            }

            return $starts;
        }

        if (! isset(self::PROFILES[$language])) {
            return [];
        }

        $script = self::PROFILES[$language]['script'];
        $letter = '\p{'.$script.'}';

        // Tamil and Telugu: "செவ்வாய், டிசம்பர் 01   Read: ..."
        // Hindi: "मंगलवार, 1 ददसंबर   पढ़ें: ..."
        $pattern = self::PROFILES[$language]['order'] === 'month_day'
            ? '/(?:^|\n)[ \t]*('.$letter.'['.$letter.' \t]{1,40}?)[ \t]*,[ \t]*('.$letter.'[^\s\n]*)[ \t]+(\d{1,2})(?=[ \t]|$)([^\n]*)/u'
            : '/(?:^|\n)[ \t]*('.$letter.'['.$letter.' \t]{1,40}?)[ \t]*,[ \t]*(\d{1,2})[ \t]+('.$letter.'[^\s\n]*)([^\n]*)/u';

        if (preg_match_all($pattern, $clean, $matches, PREG_OFFSET_CAPTURE) < 1) {
            return [];
        }

        $starts = [];

        foreach ($matches[0] as $index => $match) {
            $monthName = self::PROFILES[$language]['order'] === 'month_day'
                ? $matches[2][$index][0]
                : $matches[3][$index][0];
            $day = (int) (self::PROFILES[$language]['order'] === 'month_day'
                ? $matches[3][$index][0]
                : $matches[2][$index][0]);
            $tail = trim($matches[4][$index][0]);
            $read = '';

            if ($tail !== '' && preg_match($this->readPattern($language), $tail, $m)) {
                $read = trim($m[1]);
            }

            $starts[] = [
                'offset' => (int) $match[1],
                'length' => strlen($match[0]),
                'monthName' => $monthName,
                'day' => $day,
                'read' => $read,
            ];
        }

        return $starts;
    }

    private function readPattern(string $language): ?string
    {
        $label = self::LABELS[$language]['read'] ?? null;

        if ($label === null) {
            return null;
        }

        return '/^\s*(?:'.$label.')[^\n:]{0,6}\s*[:\-–]\s*(.*)$/u';
    }

    private function consumeReadLine(string $segment, string $language, string &$read): string
    {
        $pattern = $this->readPattern($language);

        if ($pattern === null) {
            return $segment;
        }

        $lines = explode("\n", $segment);

        foreach ($lines as $index => $line) {
            if (trim($line) === '') {
                continue;
            }

            if (preg_match($pattern, $line, $m)) {
                $read = trim($m[1]);
                unset($lines[$index]);
            }

            break;
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<int, string>  $warnings
     * @return array<string, mixed>|null
     */
    private function parseSegment(string $segment, string $date, string $read, string $language, array &$warnings): ?array
    {
        $lines = explode("\n", $segment);
        $prayerIndex = null;
        $prayerFirst = '';
        $prayerPattern = $this->prayerPattern($language);

        foreach ($lines as $index => $line) {
            if ($prayerPattern !== null && preg_match($prayerPattern, $line, $m)) {
                $prayerIndex = $index;
                $prayerFirst = $m[1];
                break;
            }
        }

        $before = $prayerIndex === null ? $lines : array_slice($lines, 0, $prayerIndex);
        $prayerLines = $prayerIndex === null
            ? []
            : array_merge([$prayerFirst], array_slice($lines, $prayerIndex + 1));

        $count = count($before);
        $index = 0;

        while ($index < $count && trim($before[$index]) === '') {
            $index++;
        }

        $titleLines = [];

        if ($language === 'en') {
            // The title sits on the first lines and is set in capitals.
            while ($index < $count && count($titleLines) < 4) {
                $candidate = trim($before[$index]);

                if ($candidate === '') {
                    if ($titleLines !== []) {
                        break;
                    }
                    $index++;
                    continue;
                }

                $hasLetter = preg_match('/\p{L}/u', $candidate) === 1;
                $hasLower = preg_match('/\p{Ll}/u', $candidate) === 1;

                if ($hasLetter && ! $hasLower) {
                    $titleLines[] = $candidate;
                    $index++;
                    continue;
                }

                break;
            }
        } else {
            // Tamil, Telugu and Hindi have no letter case. The title is the
            // first block before the verse line that starts with a quote.
            while ($index < $count && count($titleLines) < 3) {
                $candidate = trim($before[$index]);

                if ($candidate === '') {
                    // Skip one blank line when the title continues on the next line.
                    $next = $index + 1;

                    while ($next < $count && trim($before[$next]) === '') {
                        $next++;
                    }

                    if ($titleLines !== [] && $next < $count
                        && ! preg_match('/^[“"\'‘«\(]/u', trim($before[$next]))) {
                        $index = $next;
                        continue;
                    }

                    break;
                }

                if (preg_match('/^[“"\'‘«\(]/u', $candidate)) {
                    break;
                }

                $titleLines[] = $candidate;
                $index++;
            }
        }

        if ($titleLines === []) {
            while ($index < $count && trim($before[$index]) === '') {
                $index++;
            }

            if ($index < $count) {
                $titleLines[] = trim($before[$index]);
                $index++;
            }
        }

        $title = $this->text->collapseSpaces(implode(' ', $titleLines));
        $rest = trim(implode("\n", array_slice($before, $index)));

        [$verse, $bodyText] = $this->splitVerse($rest);

        if ($verse === '') {
            $warnings[] = "No separate verse line was found for {$date}. The verse stays in the body text.";
        }

        $paragraphs = $this->bodyToParagraphs($bodyText);
        $prayer = $prayerIndex === null ? '' : $this->text->collapseSpaces(implode(' ', $prayerLines));

        if ($prayerIndex === null) {
            $warnings[] = "No prayer section was found for {$date}.";
        }

        $blocks = [];

        foreach ($paragraphs as $paragraph) {
            $blocks[] = ['type' => 'paragraph', 'body' => $paragraph];
        }

        if ($prayer !== '') {
            $blocks[] = ['type' => 'prayer', 'body' => $prayer];
        }

        if ($title === '' || $blocks === []) {
            $warnings[] = "Skipped {$date}: the title or the body text is missing.";

            return null;
        }

        return [
            'language' => $language,
            'date' => $date,
            'read_verse' => $this->formatRead($read, $language),
            'title' => $title,
            'verse' => $verse,
            'blocks' => $blocks,
        ];
    }

    private function formatRead(string $read, string $language): string
    {
        $read = trim($read);

        if ($read === '') {
            return '';
        }

        return $language === 'en' ? $this->text->withReadPrefix($read) : $read;
    }

    private function prayerPattern(string $language): ?string
    {
        $label = self::LABELS[$language]['prayer'] ?? null;

        if ($label === null) {
            return null;
        }

        if ($language === 'en') {
            return '/^\s*(?:PRAYER\s*[:\-–]?|Prayer\s*[:\-–])\s*(.*)$/u';
        }

        // Broken labels in a custom font can contain a space: "பிரார்த்த னை:".
        return '/^\s*(?:'.$label.')[^\n:]{0,8}[:\-–]\s*(.*)$/u';
    }

    /**
     * Split "verse + reference" from the body that follows.
     *
     * @return array{0: string, 1: string}
     */
    private function splitVerse(string $rest): array
    {
        $rest = ltrim($rest);

        if ($rest === '') {
            return ['', ''];
        }

        $openers = ['“' => '”', '"' => '"', '‘' => '’', '«' => '»', '„' => '“'];
        $chars = preg_split('//u', $rest, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $first = $chars[0] ?? '';

        if ($first === '(') {
            $close = strpos($rest, ')');

            if ($close !== false) {
                return [
                    $this->text->collapseSpaces(substr($rest, 0, $close + 1)),
                    trim(substr($rest, $close + 1)),
                ];
            }
        }

        if (! isset($openers[$first])) {
            $lineEnd = strpos($rest, "\n");
            $firstLine = $lineEnd === false ? $rest : substr($rest, 0, $lineEnd);

            if (preg_match('/[—–-]\s*[A-Z0-9][A-Za-z0-9 ]*\s+\d+[:\-–]\d+/u', $firstLine)) {
                return [trim($firstLine), $lineEnd === false ? '' : trim(substr($rest, $lineEnd + 1))];
            }

            return ['', $rest];
        }

        $closer = $openers[$first];
        $closeIndex = null;

        for ($i = 1, $total = count($chars); $i < $total; $i++) {
            if ($chars[$i] === $closer) {
                $closeIndex = $i;
                break;
            }
        }

        if ($closeIndex === null) {
            return ['', $rest];
        }

        $quoted = implode('', array_slice($chars, 0, $closeIndex + 1));
        $after = implode('', array_slice($chars, $closeIndex + 1));
        $tailLines = explode("\n", $after);
        $tail = trim(array_shift($tailLines) ?? '');
        $verseText = $this->joinVerse($quoted, $tail);

        while (! $this->referenceLooksComplete($tail)) {
            if ($tailLines === []) {
                break;
            }

            $next = trim(array_shift($tailLines) ?? '');

            if ($next === '') {
                continue;
            }

            if ($tail === '' && ! preg_match('/^[\(—–\-]/u', $next)) {
                break;
            }

            $tail = $next;
            $verseText = $this->joinVerse($verseText, $tail);
        }

        return [$this->text->collapseSpaces($verseText), trim(implode("\n", $tailLines))];
    }

    private function joinVerse(string $base, string $next): string
    {
        if ($next === '') {
            return $base;
        }

        if ($base === '') {
            return $next;
        }

        return preg_match('/^[.,;:!?)\]]/u', $next) ? $base.$next : $base.' '.$next;
    }

    private function referenceLooksComplete(string $tail): bool
    {
        $tail = trim($tail);

        if ($tail === '') {
            return false;
        }

        if (substr_count($tail, '(') > substr_count($tail, ')')) {
            return false;
        }

        if (substr_count($tail, '[') > substr_count($tail, ']')) {
            return false;
        }

        // Ends with a book name only: "— Matthew" or "— 1 John".
        if (preg_match('/[—–-]\s*(?:\d\s*)?[A-Z][A-Za-z]+\.?\s*$/u', $tail)) {
            return false;
        }

        // Ends in the middle of a chapter and verse reference: "3:" or "3-".
        if (preg_match('/\d+[:\-–,]\s*$/u', $tail)) {
            return false;
        }

        return true;
    }

    /**
     * @return array<int, string>
     */
    private function bodyToParagraphs(string $body): array
    {
        $body = $this->text->normalizeNewlines($body);
        $chunks = preg_split('/\n\s*\n/u', trim($body)) ?: [];
        $paragraphs = [];

        foreach ($chunks as $chunk) {
            $lines = preg_split('/\n/u', trim($chunk)) ?: [];
            $current = '';

            foreach ($lines as $line) {
                $line = trim($line);

                if ($line === '') {
                    continue;
                }

                // "Dear friends," usually starts the application paragraph.
                if ($current !== ''
                    && preg_match('/^(Dear friends|Dearly beloved|Beloved|My dear|Brothers and sisters|Friends,)\b/u', $line)
                    && preg_match('/[.!?”"’)]$/u', $current)) {
                    $paragraphs[] = $current;
                    $current = $line;
                    continue;
                }

                $current = $current === '' ? $line : $current.' '.$line;
            }

            if ($current !== '') {
                $paragraphs[] = $current;
            }
        }

        return array_values(array_filter(array_map(
            fn (string $paragraph) => $this->text->collapseSpaces($paragraph),
            $paragraphs
        ), fn (string $paragraph) => $paragraph !== ''));
    }

    /**
     * @param  array<int, array{offset: int, length: int}>  $starts
     */
    private function extractEditorsRaw(string $clean, array $starts): ?string
    {
        if (preg_match("/^\s*FROM THE EDITOR[’'`]?S DESK\s*$/miu", $clean, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }

        $start = (int) $match[0][1] + strlen($match[0][0]);
        $end = $starts[0]['offset'] ?? strlen($clean);

        if ($end <= $start) {
            return null;
        }

        $raw = trim(substr($clean, $start, $end - $start));

        return $raw === '' ? null : $raw;
    }

    private function normalizeBlock(string $raw): string
    {
        $raw = $this->text->normalizeNewlines($raw);
        $chunks = preg_split('/\n\s*\n/u', trim($raw)) ?: [];
        $paragraphs = [];

        foreach ($chunks as $chunk) {
            $lines = array_filter(array_map('trim', explode("\n", $chunk)), fn (string $line) => $line !== '');
            $joined = $this->text->collapseSpaces(implode(' ', $lines));

            if ($joined !== '') {
                $paragraphs[] = $joined;
            }
        }

        return implode("\n\n", $paragraphs);
    }

    public function scriptRatio(string $text, string $language): float
    {
        $script = self::PROFILES[$language]['script'] ?? null;

        if ($script === null) {
            return 1.0;
        }

        $letters = preg_match_all('/\p{L}/u', $text);
        $inScript = preg_match_all('/\p{'.$script.'}/u', $text);

        return $letters > 0 ? $inScript / $letters : 0.0;
    }

    /**
     * @param  array<int, array<string, mixed>>  $devotions
     * @param  array{month?: ?int, year?: ?int}  $context
     */
    private function monthYearFor(array $devotions, array $context): ?string
    {
        if (! empty($context['month']) && ! empty($context['year'])) {
            return strtoupper(DateInput::monthAbbr((int) $context['month'])).(int) $context['year'];
        }

        $first = $devotions[0]['date'] ?? null;

        if (is_string($first) && DateInput::isValidDate($first)) {
            return strtoupper(DateInput::monthAbbr((int) substr($first, 5, 2))).substr($first, 0, 4);
        }

        return null;
    }
}
