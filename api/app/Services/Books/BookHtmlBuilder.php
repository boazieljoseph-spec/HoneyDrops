<?php

namespace App\Services\Books;

use App\Support\DateInput;
use App\Support\Text;

/**
 * Builds the HTML pages of one monthly book:
 * cover, Editor's desk, one page for each devotion, and the last page.
 * Chrome prints this HTML to A4 PDF. A small script on the page moves long
 * text to a continuation sheet, numbers the pages, and adds empty pages so the
 * total page count can be divided by 4.
 *
 * The cover follows the printed monthly magazine: masthead and month badge
 * at the top, the Bible verse, a picture, and the publisher strip at the bottom.
 */
class BookHtmlBuilder
{
    public function __construct(
        private BookLabels $labels,
        private Text $text,
    ) {
    }

    /**
     * @param  array<int, array{day: int, weekday: int, read_verse: string, title: string, verse: string, blocks: array<int, array{type: string, body: string}>}>  $devotions
     * @param  array{title: string, quote: string, quote_reference: string, paragraphs: array<int, string>}  $editor
     * @param  array<string, mixed>  $extra  cover and back text and images (data URIs)
     */
    public function build(string $language, int $year, int $month, array $devotions, array $editor, array $extra = []): string
    {
        $labels = $this->labels->get($language);
        $monthName = (string) $labels['months'][$month - 1];
        $monthAbbr = strtoupper(DateInput::monthAbbr($month));
        $englishMonth = strtoupper(DateInput::monthName($month));
        $coverExtra = is_array($extra['cover'] ?? null) ? $extra['cover'] : [];
        $backExtra = is_array($extra['back'] ?? null) ? $extra['back'] : [];
        $html = '<!doctype html><html lang="'.$this->e($language).'"><head><meta charset="utf-8">'
            .'<title>'.$this->e($labels['brand'].' - '.$monthName.' '.$year).'</title>'
            .'<style>'.$this->css().'</style></head><body>';

        $html .= $this->cover($labels, $monthName, $englishMonth, $year, $month, $devotions, $editor, $coverExtra);

        if ($editor['paragraphs'] !== []) {
            $html .= $this->editor($labels, $monthName, $year, $editor);
        }

        foreach ($devotions as $devotion) {
            $html .= $this->devotion($labels, $month, $monthName, $year, $devotion);
        }

        $html .= $this->backCover($labels, $monthName, $year, $backExtra);
        $html .= '<script>'.$this->script().'</script></body></html>';

        return $html;
    }

    /**
     * @param  array<string, mixed>  $labels
     * @param  array<int, array{day: int, weekday: int, read_verse: string, title: string, verse: string, blocks: array<int, array{type: string, body: string}>}>  $devotions
     * @param  array{title: string, quote: string, quote_reference: string, paragraphs: array<int, string>}  $editor
     * @param  array<string, mixed>  $extra
     */
    private function cover(array $labels, string $monthName, string $englishMonth, int $year, int $month, array $devotions, array $editor, array $extra): string
    {
        $quote = trim((string) ($extra['verse'] ?? ''));
        $quoteRef = trim((string) ($extra['verse_reference'] ?? ''));

        if ($quote === '') {
            $quote = trim($editor['quote']);
            $quoteRef = trim($editor['quote_reference']);
        }

        if ($quote === '' && isset($devotions[0])) {
            $first = $devotions[0];
            $quote = trim((string) ($first['verse'] ?: $first['title']));
            $quoteRef = $quoteRef !== '' ? $quoteRef : $this->stripReadPrefix((string) $first['read_verse']);
        }

        if ($quote === '') {
            $quote = $labels['brand_sub'];
        }

        if (mb_strlen($quote) > 200) {
            $quote = rtrim(mb_substr($quote, 0, 197)).'…';
        }

        $refHtml = $quoteRef !== '' ? '<span class="cover__ref">'.$this->e($quoteRef).'</span>' : '';
        $image = is_string($extra['image'] ?? null) ? trim($extra['image']) : '';
        $theme = $this->themeFor($quote.' '.$quoteRef);
        $art = $image !== ''
            ? '<div class="art-frame"><img class="art-photo" src="'.$this->e($image).'" alt=""></div>'
            : '<div class="art-frame art-frame--svg">'.$this->artSvg('cover', $theme).'</div>';

        return '<div class="sheet sheet--cover"><div class="cover">'
            .$this->corners()
            .'<div class="cover__inner">'
            .'<div class="cover__top">'
            .'<div class="cover__brand"><span class="cover__brand-native">'.$this->e($labels['brand']).'</span>'
            .'<span class="cover__brand-sub">'.$this->e($labels['brand_sub']).'</span></div>'
            .'<div class="cover__badge"><span class="cover__month-native">'.$this->e($monthName.' '.$year).'</span>'
            .'<span class="cover__month-en">'.$this->e($englishMonth.' '.$year).'</span></div>'
            .'</div>'
            .'<div class="cover__verse">'.$refHtml.'<p class="cover__quote">'.$this->e($quote).'</p></div>'
            .'<div class="cover__art">'.$art.'</div>'
            .'<div class="cover__publisher"><span>'.$this->e($labels['publisher_label']).'</span>'
            .'<strong>'.$this->e($labels['publisher']).'</strong></div>'
            .'</div>'
            .'<div class="cover__foot"><span>'.$this->e($labels['brand']).'</span>'
            .'<span class="cover__pill" data-page></span>'
            .'<span>'.$this->e($monthName.' '.$year).'</span></div>'
            .'</div>'
            .'</div>';
    }

    /**
     * @param  array<string, mixed>  $labels
     * @param  array{title: string, quote: string, quote_reference: string, paragraphs: array<int, string>}  $editor
     */
    private function editor(array $labels, string $monthName, int $year, array $editor): string
    {
        $title = trim($editor['title']) !== '' ? $editor['title'] : (string) $labels['editor_title'];
        $quote = trim($editor['quote']);
        $quoteRef = trim($editor['quote_reference']);
        $paragraphs = '';

        foreach ($editor['paragraphs'] as $paragraph) {
            $paragraphs .= '<p class="para">'.nl2br($this->e($paragraph)).'</p>';
        }

        $quoteHtml = '';

        if ($quote !== '') {
            $quoteHtml = '<div class="editor__quote">'.$this->e($quote)
                .($quoteRef !== '' ? '<cite>'.$this->e($quoteRef).'</cite>' : '')
                .'</div>';
        }

        return $this->contentSheet(
            $labels,
            $monthName,
            $year,
            '<p class="editor__kicker">'.$this->e($labels['editor_kicker']).'</p>'
            .'<h1 class="editor__title">'.$this->e($title).'</h1>'
            .$quoteHtml
            .'<div class="ornament"><span></span><b>✦</b><span></span></div>'
            .$paragraphs
        );
    }

    /**
     * @param  array<string, mixed>  $labels
     * @param  array{day: int, weekday: int, read_verse: string, title: string, verse: string, blocks: array<int, array{type: string, body: string}>}  $devotion
     */
    private function devotion(array $labels, int $month, string $monthName, int $year, array $devotion): string
    {
        $weekday = (string) ($labels['weekdays'][$devotion['weekday']] ?? '');
        $read = $this->stripReadPrefix($devotion['read_verse']);
        $readHtml = $read !== ''
            ? '<span class="devotion__read"><span class="devotion__read-label">'.$this->e($labels['read_label']).'</span> '.$this->e($read).'</span>'
            : '';

        $body = '<div class="devotion__top">'
            .'<span class="devotion__date"><span class="devotion__weekday">'.$this->e($weekday).'</span>'
            .'<span class="devotion__daymonth">'.$this->e($devotion['day'].' '.$monthName).'</span></span>'
            .$readHtml
            .'</div>'
            .'<h1 class="devotion__title">'.$this->e($devotion['title']).'</h1>';

        if (trim($devotion['verse']) !== '') {
            $body .= '<div class="devotion__verse">'.$this->e($devotion['verse']).'</div>';
        }

        $body .= '<div class="ornament"><span></span><b>✦</b><span></span></div>';

        foreach ($devotion['blocks'] as $block) {
            $text = trim((string) ($block['body'] ?? ''));

            if ($text === '') {
                continue;
            }

            if ($block['type'] === 'prayer') {
                $body .= '<div class="prayer"><span class="prayer__label">'.$this->e($labels['prayer_label']).'</span>'
                    .'<p class="para">'.nl2br($this->e($text)).'</p></div>';
            } elseif ($block['type'] === 'heading') {
                $body .= '<h2 class="heading">'.$this->e($text).'</h2>';
            } else {
                $body .= '<p class="para">'.nl2br($this->e($text)).'</p>';
            }
        }

        return $this->contentSheet($labels, $monthName, $year, $body, 'sheet--devotion');
    }

    /**
     * @param  array<string, mixed>  $labels
     */
    private function contentSheet(array $labels, string $monthName, int $year, string $body, string $class = ''): string
    {
        $sheetClass = trim('sheet sheet--content '.$class);

        return '<div class="'.$this->e($sheetClass).'">'
            .'<header class="page-head"><span>'.$this->e($labels['brand']).'</span>'
            .'<span>'.$this->e($monthName.' '.$year).'</span></header>'
            .'<div class="page-flow" data-flow>'.$body.'</div>'
            .'<footer class="page-foot"><span>'.$this->e($labels['brand_sub']).'</span>'
            .'<span class="page-foot__pill" data-page></span>'
            .'<span>'.$this->e($monthName.' '.$year).'</span></footer>'
            .'</div>';
    }

    /**
     * @param  array<string, mixed>  $labels
     * @param  array<string, mixed>  $extra
     */
    private function backCover(array $labels, string $monthName, int $year, array $extra): string
    {
        $website = (string) config('honey.books.website', 'https://www.honeydropsonline.com');
        $email = (string) config('honey.books.email', 'honeydrops.dailydevotion@gmail.com');
        $phone = (string) config('honey.books.phone', '9444456177');
        $legal = trim((string) config('honey.books.legal', ''));
        $title = trim((string) ($extra['title'] ?? ''));
        $message = trim((string) ($extra['message'] ?? ''));
        $verse = trim((string) ($extra['verse'] ?? ''));
        $verseRef = trim((string) ($extra['verse_reference'] ?? ''));
        $image = is_string($extra['image'] ?? null) ? trim($extra['image']) : '';
        $theme = $this->themeFor($title.' '.$message.' '.$verse.' '.$verseRef);
        $art = $image !== ''
            ? '<div class="art-frame"><img class="art-photo" src="'.$this->e($image).'" alt=""></div>'
            : '<div class="art-frame art-frame--svg">'.$this->artSvg('back', $theme).'</div>';
        $heading = $title !== '' ? $title : (string) $labels['back_title'];
        $card = '<div class="back__card">'
            .'<div class="back__ornament"><span></span><b>✦</b><span></span></div>'
            .'<p class="back__kicker">'.$this->e($labels['brand_sub']).'</p>'
            .'<h1 class="back__title">'.$this->e($heading).'</h1>';

        if ($verse !== '') {
            $card .= '<div class="back__verse"><p>'.$this->e($verse).'</p>'
                .($verseRef !== '' ? '<cite>'.$this->e($verseRef).'</cite>' : '')
                .'</div>';
        }

        if ($message !== '') {
            foreach ($this->text->splitParagraphs($message) as $paragraph) {
                $card .= '<p class="para back__message">'.nl2br($this->e($paragraph)).'</p>';
            }
        } else {
            $card .= '<p class="back__address">'.$this->e($labels['address']).'</p>';
        }

        $card .= '<div class="back__rows">'
            .'<div class="back__row"><span>'.$this->e($labels['phone_label']).'</span><strong>'.$this->e($phone).'</strong></div>'
            .'<div class="back__row"><span>'.$this->e($labels['website_label']).'</span><strong>'.$this->e($website).'</strong></div>'
            .'<div class="back__row"><span>'.$this->e($labels['email_label']).'</span><strong>'.$this->e($email).'</strong></div>'
            .'</div>'
            .'<div class="back__publisher"><span>'.$this->e($labels['publisher_label']).'</span>'
            .'<strong>'.$this->e($labels['publisher']).'</strong></div>'
            .'</div>';

        return '<div class="sheet sheet--back">'
            .$this->corners()
            .'<svg class="back__deco" viewBox="0 0 640 900" preserveAspectRatio="none" aria-hidden="true">'
            .'<path d="M520 90 C 520 90 610 230 610 310 a90 90 0 0 1 -180 0 C 430 230 520 90 520 90 Z" fill="rgba(255,221,140,0.12)"/>'
            .'<path d="M90 520 C 90 520 156 620 156 680 a66 66 0 0 1 -132 0 C 24 620 90 520 90 520 Z" fill="rgba(255,221,140,0.10)"/>'
            .'<circle cx="590" cy="690" r="120" fill="rgba(255,221,140,0.07)"/>'
            .'<circle cx="60" cy="160" r="90" fill="rgba(255,255,255,0.05)"/>'
            .'</svg>'
            .'<div class="back__top"><span class="back__brand">'.$this->e($labels['brand']).'</span>'
            .'<span class="back__sub">'.$this->e($labels['brand_sub']).'</span></div>'
            .'<div class="back__art">'.$art.'</div>'
            .$card
            .($legal !== '' ? '<p class="back__legal">'.$this->e($legal).'</p>' : '')
            .'<footer class="back__foot"><span>'.$this->e($labels['brand']).'</span>'
            .'<span class="back__pill" data-page></span>'
            .'<span>'.$this->e($monthName.' '.$year).'</span></footer>'
            .'</div>';
    }

    private function corners(): string
    {
        return '<span class="gold-corner gold-corner--tl"></span>'
            .'<span class="gold-corner gold-corner--tr"></span>'
            .'<span class="gold-corner gold-corner--bl"></span>'
            .'<span class="gold-corner gold-corner--br"></span>';
    }

    /**
     * Pick the picture theme from the verse and message words.
     */
    private function themeFor(string $text): string
    {
        $value = mb_strtolower($text);

        if (preg_match('/shepherd|psalm\s*23|staff|flock|sheep|lamb|போஷிக்க|மேய்ப்பர்|కాపరి|गड़रिया|चरवाह|भेड़/u', $value)) {
            return 'shepherd';
        }

        if (preg_match('/water|river|sea|ocean|fountain|thirst|stream|well|rain|flood|நீர்|ஆறு|నీరు|నది|जल|नदी|वर्षा/u', $value)) {
            return 'water';
        }

        if (preg_match('/light|lamp|shine|star|sun|dawn|daybreak|morning|ஒளி|விளக்கு|வెలుగు|దీపం|प्रकाश|ज्योति|दीपक/u', $value)) {
            return 'light';
        }

        if (preg_match('/peace|rest|comfort|heart|love|hope|grace|அமைதி|శాంతి|शांति|शान्ति/u', $value)) {
            return 'peace';
        }

        return 'drop';
    }

    /**
     * A colourful illustration for the cover or the last page. The theme
     * changes the picture to match the verse or the message.
     */
    private function artSvg(string $scope, string $theme): string
    {
        $palettes = [
            'drop' => ['glow' => '#ffe9a8', 'a' => '#fff7c9', 'b' => '#f8c552', 'c' => '#d97a1c', 'h1' => '#3a3a86', 'h2' => '#121a45', 'ray' => '#ffe3a1'],
            'light' => ['glow' => '#fff3c4', 'a' => '#ffffff', 'b' => '#ffd76a', 'c' => '#e08a2b', 'h1' => '#4b3a8f', 'h2' => '#1a1445', 'ray' => '#ffeeb8'],
            'water' => ['glow' => '#cdeeff', 'a' => '#f0fbff', 'b' => '#7cc8ea', 'c' => '#2c7fb0', 'h1' => '#1f3c7a', 'h2' => '#0b1d47', 'ray' => '#d8f2ff'],
            'shepherd' => ['glow' => '#fff0b8', 'a' => '#f7f4c9', 'b' => '#e6c25a', 'c' => '#a8761e', 'h1' => '#2f5c4c', 'h2' => '#122c26', 'ray' => '#fff3c9'],
            'peace' => ['glow' => '#ffe7d1', 'a' => '#fff6e0', 'b' => '#f2b96b', 'c' => '#b56a3a', 'h1' => '#5a3a7a', 'h2' => '#1f1745', 'ray' => '#ffe9c9'],
        ];
        $palette = $palettes[$theme] ?? $palettes['drop'];
        $id = 'hd'.ucfirst($scope).ucfirst($theme);
        $rays = '';

        foreach ([15, 35, 55, 75, 95, 115, 135, 155] as $angle) {
            $rays .= '<polygon points="320,232 304,-40 336,-40" transform="rotate('.$angle.' 320 232)"/>';
        }

        $stars = '<circle cx="88" cy="70" r="3"/><circle cx="168" cy="104" r="2"/>'
            .'<circle cx="486" cy="58" r="3.2"/><circle cx="566" cy="132" r="2.2"/>'
            .'<circle cx="72" cy="160" r="2"/><circle cx="430" cy="96" r="1.8"/>'
            .'<circle cx="240" cy="52" r="1.6"/>';

        $branches = '<g fill="none" stroke="'.$palette['b'].'" stroke-width="4.5" stroke-linecap="round" opacity="0.9">'
            .'<path d="M228 322 C 170 296 136 246 150 180"/>'
            .'<path d="M412 322 C 470 296 504 246 490 180"/></g>'
            .'<g fill="'.$palette['b'].'" opacity="0.9">'
            .'<ellipse cx="150" cy="176" rx="9" ry="17" transform="rotate(-28 150 176)"/>'
            .'<ellipse cx="138" cy="220" rx="9" ry="17" transform="rotate(-58 138 220)"/>'
            .'<ellipse cx="158" cy="258" rx="9" ry="17" transform="rotate(-70 158 258)"/>'
            .'<ellipse cx="192" cy="288" rx="9" ry="17" transform="rotate(-78 192 288)"/>'
            .'<ellipse cx="490" cy="176" rx="9" ry="17" transform="rotate(28 490 176)"/>'
            .'<ellipse cx="502" cy="220" rx="9" ry="17" transform="rotate(58 502 220)"/>'
            .'<ellipse cx="482" cy="258" rx="9" ry="17" transform="rotate(70 482 258)"/>'
            .'<ellipse cx="448" cy="288" rx="9" ry="17" transform="rotate(78 448 288)"/></g>';

        $template = <<<'SVG'
<svg viewBox="0 0 640 400" preserveAspectRatio="xMidYMid meet" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
  <defs>
    <radialGradient id="__ID__Glow" cx="50%" cy="58%" r="52%">
      <stop offset="0%" stop-color="__GLOW__" stop-opacity="0.95"/>
      <stop offset="55%" stop-color="__B__" stop-opacity="0.35"/>
      <stop offset="100%" stop-color="__B__" stop-opacity="0"/>
    </radialGradient>
    <linearGradient id="__ID__Drop" x1="0" y1="0" x2="0.3" y2="1">
      <stop offset="0%" stop-color="__A__"/>
      <stop offset="45%" stop-color="__B__"/>
      <stop offset="100%" stop-color="__C__"/>
    </linearGradient>
    <linearGradient id="__ID__HillBack" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0%" stop-color="__H1__" stop-opacity="0.85"/>
      <stop offset="100%" stop-color="__H2__" stop-opacity="0.95"/>
    </linearGradient>
    <linearGradient id="__ID__HillFront" x1="0" y1="0" x2="0" y2="1">
      <stop offset="0%" stop-color="__H1__"/>
      <stop offset="100%" stop-color="__H2__"/>
    </linearGradient>
  </defs>
  <g opacity="0.14" fill="__RAY__">__RAYS__</g>
  <circle cx="320" cy="232" r="190" fill="url(#__ID__Glow)"/>
  <g fill="#fff1c4">__STARS__</g>
  <g fill="#ffe6a6" transform="translate(532 42)"><path d="M0 -12 L3 -3 L12 0 L3 3 L0 12 L-3 3 L-12 0 L-3 -3 Z"/></g>
  <g fill="#ffe6a6" transform="translate(120 42) scale(0.8)"><path d="M0 -12 L3 -3 L12 0 L3 3 L0 12 L-3 3 L-12 0 L-3 -3 Z"/></g>
  <path d="M0 318 C 90 268 170 286 250 300 C 350 316 430 268 520 278 C 575 284 614 280 640 286 L640 400 L0 400 Z" fill="url(#__ID__HillBack)"/>
  <path d="M0 342 C 80 312 160 326 240 336 C 330 348 400 316 480 322 C 548 328 604 344 640 336 L640 400 L0 400 Z" fill="url(#__ID__HillFront)"/>
  __BRANCHES__
  __MOTIF__
</svg>
SVG;

        return str_replace(
            ['__ID__', '__GLOW__', '__A__', '__B__', '__C__', '__H1__', '__H2__', '__RAY__', '__RAYS__', '__STARS__', '__BRANCHES__', '__MOTIF__'],
            [$id, $palette['glow'], $palette['a'], $palette['b'], $palette['c'], $palette['h1'], $palette['h2'], $palette['ray'], $rays, $stars, $branches, $this->artMotif($theme, $id, $palette)],
            $template
        );
    }

    /**
     * @param  array<string, string>  $palette
     */
    private function artMotif(string $theme, string $id, array $palette): string
    {
        $cross = '<g fill="#fffaf0"><rect x="311" y="214" width="18" height="124" rx="4"/>'
            .'<rect x="278" y="246" width="84" height="18" rx="4"/></g>';
        $drop = '<path d="M320 92 C 320 92 240 200 240 258 a80 80 0 0 0 160 0 C 400 200 320 92 320 92 Z" '
            .'fill="url(#'.$id.'Drop)" stroke="#fff4cf" stroke-width="3.5"/>'
            .'<ellipse cx="286" cy="262" rx="13" ry="30" transform="rotate(18 286 262)" fill="#ffffff" opacity="0.38"/>'
            .$cross;

        if ($theme === 'light') {
            $beams = '';

            for ($i = 0; $i < 12; $i++) {
                $beams .= '<line x1="320" y1="232" x2="320" y2="34" stroke="'.$palette['a'].'" stroke-width="2.4" opacity="0.4" transform="rotate('.($i * 30).' 320 232)"/>';
            }

            return '<g>'.$beams.'</g>'
                .'<circle cx="320" cy="232" r="132" fill="url(#'.$id.'Glow)" opacity="0.9"/>'
                .'<g fill="#fff8e2"><rect x="306" y="136" width="28" height="196" rx="7"/>'
                .'<rect x="246" y="196" width="148" height="28" rx="7"/></g>'
                .'<circle cx="320" cy="232" r="150" fill="none" stroke="'.$palette['b'].'" stroke-width="2" opacity="0.55"/>';
        }

        if ($theme === 'water') {
            return '<g fill="none" stroke="'.$palette['b'].'" stroke-width="3" opacity="0.75">'
                .'<path d="M110 336 C 160 316 200 356 250 336 C 300 316 340 356 390 336 C 440 316 480 356 530 336"/>'
                .'<path d="M130 360 C 180 340 220 380 270 360 C 320 340 360 380 410 360 C 460 340 500 380 550 360"/>'
                .'</g>'
                .str_replace('#fffaf0', '#ffffff', $drop);
        }

        if ($theme === 'shepherd') {
            return '<path d="M226 322 C 226 244 226 150 226 104 C 226 56 298 48 322 94 C 333 116 320 140 296 140" '
                .'fill="none" stroke="url(#'.$id.'Drop)" stroke-width="9" stroke-linecap="round"/>'
                .'<g transform="translate(24 -12)">'.str_replace(
                    ['x="311" y="214" width="18" height="124"', 'x="278" y="246" width="84" height="18"'],
                    ['x="311" y="196" width="20" height="146"', 'x="270" y="232" width="102" height="20"'],
                    $cross
                ).'</g>'
                .'<g fill="none" stroke="'.$palette['a'].'" stroke-width="3" opacity="0.55">'
                .'<path d="M420 320 C 450 306 486 310 520 300"/>'
                .'<path d="M130 330 C 160 318 190 320 220 312"/></g>';
        }

        if ($theme === 'peace') {
            $leaves = '';

            for ($i = 0; $i < 18; $i++) {
                $leaves .= '<ellipse cx="320" cy="112" rx="8" ry="19" fill="url(#'.$id.'Drop)" opacity="0.9" transform="rotate('.($i * 20).' 320 232)"/>';
            }

            return $leaves
                .'<circle cx="320" cy="232" r="106" fill="none" stroke="'.$palette['b'].'" stroke-width="2" opacity="0.5"/>'
                .'<g transform="translate(320 232) scale(0.64) translate(-320 -232)">'.$drop.'</g>';
        }

        return $drop;
    }

    private function stripReadPrefix(string $value): string
    {
        $value = trim($value);
        $value = preg_replace('/^\s*read\s*[:\-–]\s*/iu', '', $value) ?? $value;
        $value = preg_replace('/^\s*(?:வாசிக்க|வாச|చదవండి|చదవ|पढ़ें|पढ)\s*[:\-–]\s*/u', '', $value) ?? $value;

        return trim($value);
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function css(): string
    {
        return <<<'CSS'
@page { size: A4; margin: 0; }
* { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
html, body { margin: 0; padding: 0; background: #ffffff; }
body {
  font-family: 'Nirmala UI', 'Noto Sans Tamil', 'Noto Sans Telugu', 'Noto Sans Devanagari', 'Latha', 'Arial', sans-serif;
  color: #1c2a26;
  font-size: 11pt;
  line-height: 1.55;
}
p { text-align: justify; text-justify: inter-word; }
.sheet {
  position: relative;
  width: 210mm;
  height: 296.6mm;
  overflow: hidden;
  break-after: page;
  page-break-after: always;
  background: #fffdf8;
}
.sheet:last-child { break-after: auto; page-break-after: auto; }
.sheet--blank { background: #fffdf8; }

/* ---------- Shared gold corners ---------- */
.gold-corner {
  position: absolute;
  width: 11mm;
  height: 11mm;
  z-index: 4;
  pointer-events: none;
  border: 0 solid rgba(255, 224, 150, 0.9);
}
.gold-corner--tl { top: 10.4mm; left: 10.4mm; border-top-width: 0.7mm; border-left-width: 0.7mm; border-top-left-radius: 2.4mm; }
.gold-corner--tr { top: 10.4mm; right: 10.4mm; border-top-width: 0.7mm; border-right-width: 0.7mm; border-top-right-radius: 2.4mm; }
.gold-corner--bl { bottom: 10.4mm; left: 10.4mm; border-bottom-width: 0.7mm; border-left-width: 0.7mm; border-bottom-left-radius: 2.4mm; }
.gold-corner--br { bottom: 10.4mm; right: 10.4mm; border-bottom-width: 0.7mm; border-right-width: 0.7mm; border-bottom-right-radius: 2.4mm; }

/* ---------- Art frame (uploaded photo or themed drawing) ---------- */
.art-frame {
  position: relative;
  width: 100%;
  height: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
  border-radius: 5mm;
  overflow: hidden;
}
.art-frame--svg {
  background: radial-gradient(80% 70% at 50% 45%, rgba(255, 220, 150, 0.16), rgba(15, 12, 46, 0) 72%);
  border: 0.4mm solid rgba(255, 220, 150, 0.38);
  box-shadow: inset 0 0 8mm rgba(255, 214, 130, 0.12);
}
.art-frame--svg svg { width: 100%; height: 100%; }
.art-photo {
  display: block;
  width: 100%;
  height: 100%;
  object-fit: cover;
  border: 0.6mm solid rgba(255, 224, 160, 0.9);
  border-radius: 4.5mm;
  box-shadow: 0 3mm 10mm rgba(0, 0, 0, 0.42);
}

/* ---------- Cover ---------- */
.sheet--cover { background: #17153f; }
.cover {
  position: relative;
  width: 100%;
  height: 100%;
  color: #fff7e6;
  background:
    radial-gradient(120% 78% at 50% 97%, rgba(255, 196, 86, 0.55) 0%, rgba(255, 196, 86, 0) 55%),
    radial-gradient(70% 45% at 12% 8%, rgba(255, 214, 130, 0.2) 0%, rgba(255, 214, 130, 0) 70%),
    radial-gradient(60% 40% at 92% 22%, rgba(255, 130, 150, 0.16) 0%, rgba(255, 130, 150, 0) 70%),
    linear-gradient(170deg, #121035 0%, #2b1f63 30%, #7b2d6b 55%, #c6543f 79%, #f19a3e 100%);
}
.cover::before {
  content: '';
  position: absolute;
  inset: 6.5mm;
  border: 0.55mm solid rgba(255, 214, 130, 0.6);
  border-radius: 4.5mm;
  pointer-events: none;
}
.cover::after {
  content: '';
  position: absolute;
  inset: 8.3mm;
  border: 0.25mm solid rgba(255, 214, 130, 0.34);
  border-radius: 3mm;
  pointer-events: none;
}
.cover__inner {
  position: relative;
  z-index: 2;
  height: 100%;
  padding: 13mm 16mm 17mm;
  display: flex;
  flex-direction: column;
}
.cover__top { display: flex; align-items: flex-start; justify-content: space-between; gap: 6mm; }
.cover__brand-native {
  display: block;
  font-size: 33pt;
  font-weight: 700;
  line-height: 1.12;
  color: #fff3d0;
  text-shadow: 0 1mm 3mm rgba(0, 0, 0, 0.35);
}
.cover__brand-sub {
  display: block;
  margin-top: 2mm;
  font-size: 11.5pt;
  font-style: italic;
  letter-spacing: 1.2pt;
  color: #ffd98a;
}
.cover__badge {
  flex: none;
  margin-top: 1mm;
  padding: 3mm 4.6mm;
  border-radius: 3.2mm;
  background: linear-gradient(160deg, #fff8e6, #ffe3ad);
  border: 0.4mm solid rgba(255, 255, 255, 0.65);
  box-shadow: 0 1.5mm 4mm rgba(0, 0, 0, 0.35);
  color: #5b2a12;
  text-align: center;
}
.cover__month-native { display: block; font-size: 15pt; font-weight: 700; line-height: 1.2; }
.cover__month-en {
  display: block;
  margin-top: 0.8mm;
  font-size: 8pt;
  font-weight: 800;
  letter-spacing: 1.2pt;
  color: #8a4a1c;
}
.cover__verse {
  margin: 5.5mm auto 0;
  width: 100%;
  padding: 3.8mm 7mm;
  border-radius: 4.5mm;
  background: rgba(15, 12, 46, 0.38);
  border: 0.4mm solid rgba(255, 220, 150, 0.42);
  box-shadow: inset 0 0 5mm rgba(255, 214, 130, 0.08);
  text-align: center;
}
.cover__ref {
  display: block;
  margin-bottom: 1.4mm;
  font-size: 12pt;
  font-weight: 700;
  letter-spacing: 0.4pt;
  color: #ffdc92;
}
.cover__quote { margin: 0; font-size: 13.5pt; line-height: 1.45; font-weight: 600; color: #fff8ea; text-align: center; }
.cover__art {
  flex: 1 1 auto;
  min-height: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 3mm 0;
}
.cover__art .art-frame { height: 100%; max-height: 118mm; }
.cover__publisher {
  margin-top: auto;
  padding: 3.4mm 6mm;
  border-radius: 4mm;
  background: linear-gradient(180deg, rgba(255, 248, 230, 0.96), rgba(255, 233, 190, 0.94));
  border: 0.4mm solid rgba(255, 255, 255, 0.7);
  box-shadow: 0 1.5mm 4mm rgba(0, 0, 0, 0.3);
  color: #4a2a15;
  text-align: center;
}
.cover__publisher span {
  display: block;
  font-size: 8.5pt;
  font-weight: 800;
  letter-spacing: 1pt;
  text-transform: uppercase;
  color: #8a5a22;
}
.cover__publisher strong { display: block; margin-top: 0.8mm; font-size: 12.5pt; line-height: 1.35; }
.cover__foot {
  position: absolute;
  left: 15mm;
  right: 15mm;
  bottom: 4.6mm;
  z-index: 2;
  display: flex;
  align-items: center;
  justify-content: space-between;
  font-size: 8pt;
  letter-spacing: 0.6pt;
  color: #ffe6b8;
}
.cover__pill, .back__pill {
  display: inline-grid;
  place-items: center;
  min-width: 8mm;
  height: 6mm;
  padding: 0 2mm;
  border-radius: 999px;
  background: rgba(255, 248, 232, 0.16);
  border: 0.3mm solid rgba(255, 230, 180, 0.6);
  color: #fff4d8;
  font-weight: 700;
}

/* ---------- Content pages ---------- */
.sheet--content {
  padding: 12mm 17mm 20mm;
  display: flex;
  flex-direction: column;
  background:
    radial-gradient(120% 70% at 50% 0%, #fffaf0 0%, rgba(255, 250, 240, 0) 60%),
    #fffdf8;
}
.page-head {
  flex: none;
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding-bottom: 2.8mm;
  margin-bottom: 5.5mm;
  border-bottom: 0.35mm solid #e2d3b2;
  color: #7a5a24;
  font-size: 8pt;
  font-weight: 800;
  letter-spacing: 1pt;
  text-transform: uppercase;
}
.page-flow { flex: 1 1 0; min-height: 0; overflow: hidden; }
.page-foot {
  position: absolute;
  left: 17mm;
  right: 17mm;
  bottom: 7.5mm;
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding-top: 2.4mm;
  border-top: 0.35mm solid #e2d3b2;
  color: #6b5a3a;
  font-size: 8pt;
  letter-spacing: 0.6pt;
}
.page-foot__pill {
  display: inline-grid;
  place-items: center;
  min-width: 8mm;
  height: 6mm;
  padding: 0 2mm;
  border-radius: 999px;
  background: #0e3b2e;
  color: #fff6df;
  font-size: 8pt;
  font-weight: 700;
}

/* ---------- Devotion ---------- */
.devotion__top { display: flex; align-items: center; justify-content: space-between; gap: 4mm; }
.devotion__date {
  display: inline-flex;
  align-items: center;
  gap: 2.4mm;
  padding: 1.7mm 4mm 1.7mm 4.4mm;
  border-radius: 999px;
  background: linear-gradient(120deg, #0e3b2e, #1d5d49);
  color: #fff6df;
}
.devotion__weekday { font-size: 10.5pt; font-weight: 700; }
.devotion__daymonth {
  padding-left: 2.4mm;
  border-left: 0.3mm solid rgba(255, 246, 223, 0.4);
  font-size: 10.5pt;
  font-weight: 700;
  color: #ffe2a6;
}
.devotion__read { font-size: 10pt; font-weight: 700; color: #7a4a12; text-align: right; }
.devotion__read-label {
  color: #b97a22;
  font-size: 8.5pt;
  font-weight: 800;
  letter-spacing: 0.4pt;
  text-transform: uppercase;
}
.devotion__title {
  margin: 4.6mm 0 3.4mm;
  font-size: 19.5pt;
  font-weight: 700;
  line-height: 1.25;
  text-align: center;
  color: #0e3b2e;
}
.devotion__verse {
  margin: 0 auto 3.4mm;
  padding: 3.2mm 6mm;
  max-width: 162mm;
  border-left: 0.8mm solid #b97a22;
  border-right: 0.8mm solid #b97a22;
  border-radius: 2mm;
  background: #fbf4e3;
  color: #4c3a1a;
  font-size: 11.5pt;
  font-style: italic;
  font-weight: 600;
  line-height: 1.5;
  text-align: center;
}
.ornament {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 3mm;
  margin: 1.8mm 0 3.8mm;
  color: #b97a22;
  font-size: 10pt;
}
.ornament span {
  display: block;
  width: 28mm;
  height: 0.3mm;
  background: linear-gradient(90deg, rgba(201, 163, 90, 0), #c9a35a, rgba(201, 163, 90, 0));
}
.para { margin: 0 0 3.4mm; font-size: 11.5pt; line-height: 1.62; text-align: justify; text-justify: inter-word; }
.heading { margin: 1.5mm 0 2.8mm; font-size: 13pt; line-height: 1.35; color: #0e3b2e; }
.prayer {
  margin: 3.6mm 0 0;
  padding: 3.8mm 5.4mm;
  border-radius: 3mm;
  border: 0.35mm solid #c5dcc9;
  border-left: 1mm solid #1d5d49;
  background: linear-gradient(180deg, #eef6ef, #e3f0e7);
}
.prayer__label {
  display: block;
  margin-bottom: 1.4mm;
  color: #1d5d49;
  font-size: 8.5pt;
  font-weight: 800;
  letter-spacing: 1pt;
  text-transform: uppercase;
}
.prayer .para { margin: 0; font-size: 11pt; text-align: justify; text-justify: inter-word; }

/* Keep each daily devotion on its assigned page. The browser adds one of the
   fit classes below only when the normal typography would overflow. */
.sheet--devotion { padding: 9mm 14mm 17mm; }
.sheet--devotion .page-head { margin-bottom: 3mm; padding-bottom: 1.8mm; }
.sheet--devotion .devotion__title { margin: 3mm 0 2mm; }
.sheet--devotion .devotion__verse { margin-bottom: 2mm; padding: 2.2mm 4.5mm; }
.sheet--devotion .ornament { margin: 1mm 0 2mm; gap: 2mm; }
.sheet--devotion .ornament span { width: 22mm; }
.sheet--devotion .para { margin-bottom: 2mm; letter-spacing: -0.04pt; word-spacing: -0.05pt; }
.sheet--devotion .heading { margin: 1mm 0 1.4mm; }
.sheet--devotion .prayer { margin-top: 1.8mm; padding: 2mm 3.4mm; }
.sheet--devotion .prayer__label { margin-bottom: 0.7mm; }
.sheet--devotion .prayer .para { margin: 0; }
.sheet--devotion.devotion-fit-1 .para { font-size: 10.5pt; line-height: 1.4; }
.sheet--devotion.devotion-fit-1 .devotion__title { font-size: 17.5pt; line-height: 1.14; margin: 2.3mm 0 1.6mm; }
.sheet--devotion.devotion-fit-1 .devotion__verse { font-size: 10.3pt; line-height: 1.3; padding: 1.8mm 3.6mm; }
.sheet--devotion.devotion-fit-1 .heading { font-size: 11.5pt; line-height: 1.2; }
.sheet--devotion.devotion-fit-2 .para { font-size: 9.5pt; line-height: 1.28; margin-bottom: 1.2mm; }
.sheet--devotion.devotion-fit-2 .devotion__title { font-size: 15.5pt; line-height: 1.08; margin: 1.5mm 0 1mm; letter-spacing: -0.15pt; }
.sheet--devotion.devotion-fit-2 .devotion__verse { font-size: 9.2pt; line-height: 1.2; margin-bottom: 1mm; padding: 1.2mm 2.5mm; }
.sheet--devotion.devotion-fit-2 .ornament { margin: 0.5mm 0 1mm; font-size: 8pt; }
.sheet--devotion.devotion-fit-2 .heading { font-size: 10.5pt; line-height: 1.12; margin: 0.5mm 0 0.8mm; }
.sheet--devotion.devotion-fit-2 .prayer { margin-top: 1mm; padding: 1.2mm 2.4mm; }
.sheet--devotion.devotion-fit-3 .para { font-size: 8.5pt; line-height: 1.16; margin-bottom: 0.8mm; letter-spacing: -0.1pt; word-spacing: -0.12pt; }
.sheet--devotion.devotion-fit-3 .devotion__top { gap: 1.5mm; }
.sheet--devotion.devotion-fit-3 .devotion__date { padding: 0.8mm 2.3mm; gap: 1mm; }
.sheet--devotion.devotion-fit-3 .devotion__weekday,
.sheet--devotion.devotion-fit-3 .devotion__daymonth { font-size: 8.5pt; }
.sheet--devotion.devotion-fit-3 .devotion__title { font-size: 13.5pt; line-height: 1.04; margin: 1mm 0 0.6mm; }
.sheet--devotion.devotion-fit-3 .devotion__verse { font-size: 8.2pt; line-height: 1.1; margin-bottom: 0.6mm; padding: 0.8mm 1.8mm; }
.sheet--devotion.devotion-fit-3 .ornament { margin: 0.2mm 0 0.6mm; font-size: 7pt; }
.sheet--devotion.devotion-fit-3 .ornament span { width: 16mm; }
.sheet--devotion.devotion-fit-3 .heading { font-size: 9.5pt; line-height: 1.06; margin: 0.3mm 0 0.5mm; }
.sheet--devotion.devotion-fit-3 .prayer { margin-top: 0.5mm; padding: 0.7mm 1.5mm; }
.sheet--devotion.devotion-fit-3 .prayer__label { font-size: 7pt; margin-bottom: 0.3mm; }
.sheet--devotion.devotion-fit-4 .para { font-size: 7.6pt; line-height: 1.06; margin-bottom: 0.4mm; letter-spacing: -0.16pt; word-spacing: -0.2pt; }
.sheet--devotion.devotion-fit-4 .page-head { font-size: 6.5pt; margin-bottom: 1.5mm; padding-bottom: 0.8mm; }
.sheet--devotion.devotion-fit-4 .devotion__title { font-size: 11.8pt; line-height: 1; margin: 0.7mm 0 0.4mm; letter-spacing: -0.2pt; }
.sheet--devotion.devotion-fit-4 .devotion__verse { font-size: 7.3pt; line-height: 1.02; margin-bottom: 0.3mm; padding: 0.5mm 1mm; }
.sheet--devotion.devotion-fit-4 .ornament { margin: 0 0 0.3mm; font-size: 6pt; }
.sheet--devotion.devotion-fit-4 .ornament span { width: 12mm; }
.sheet--devotion.devotion-fit-4 .heading { font-size: 8.3pt; line-height: 1; margin: 0.2mm 0 0.3mm; }
.sheet--devotion.devotion-fit-4 .prayer { margin-top: 0.3mm; padding: 0.4mm 0.8mm; border-left-width: 0.6mm; }
.sheet--devotion.devotion-fit-4 .prayer__label { font-size: 6pt; margin-bottom: 0; letter-spacing: 0.4pt; }
.sheet--devotion.devotion-fit-5 .para { font-size: 6.8pt; line-height: 1; margin-bottom: 0.2mm; letter-spacing: -0.2pt; word-spacing: -0.25pt; }
.sheet--devotion.devotion-fit-5 .devotion__title { font-size: 10pt; line-height: 1; margin: 0.4mm 0 0.2mm; }
.sheet--devotion.devotion-fit-5 .devotion__verse { font-size: 6.6pt; line-height: 1; margin-bottom: 0.2mm; padding: 0.3mm 0.6mm; }
.sheet--devotion.devotion-fit-5 .heading { font-size: 7.2pt; line-height: 1; margin: 0.1mm 0 0.2mm; }
.sheet--devotion.devotion-fit-5 .prayer { margin-top: 0.2mm; padding: 0.25mm 0.5mm; }
.sheet--devotion.devotion-fit-6 .para { font-size: 6pt; line-height: 1; margin-bottom: 0; letter-spacing: -0.25pt; word-spacing: -0.3pt; }
.sheet--devotion.devotion-fit-6 .devotion__title { font-size: 8.8pt; line-height: 1; margin: 0.2mm 0; }
.sheet--devotion.devotion-fit-6 .devotion__verse { font-size: 5.8pt; line-height: 1; margin-bottom: 0; padding: 0.15mm 0.3mm; }
.sheet--devotion.devotion-fit-6 .ornament { display: none; }
.sheet--devotion.devotion-fit-6 .heading { font-size: 6.4pt; line-height: 1; margin: 0; }
.sheet--devotion.devotion-fit-6 .prayer { margin-top: 0; padding: 0.1mm 0.2mm; }
.sheet--devotion.devotion-fit-6 .prayer__label { font-size: 5pt; margin: 0; }

/* ---------- Editor's desk ---------- */
.editor__kicker {
  margin: 1.5mm 0 2mm;
  text-align: center;
  color: #b97a22;
  font-size: 9pt;
  font-weight: 800;
  letter-spacing: 1.6pt;
  text-transform: uppercase;
}
.editor__title {
  margin: 0 0 4mm;
  text-align: center;
  font-size: 24pt;
  font-weight: 700;
  line-height: 1.2;
  color: #0e3b2e;
}
.editor__quote {
  margin: 0 auto 3mm;
  padding: 3.4mm 6mm;
  max-width: 162mm;
  border-left: 0.8mm solid #b97a22;
  border-right: 0.8mm solid #b97a22;
  border-radius: 2.5mm;
  background: #fbf4e3;
  color: #4c3a1a;
  font-size: 12pt;
  font-style: italic;
  font-weight: 600;
  text-align: center;
}
.editor__quote cite {
  display: block;
  margin-top: 1.4mm;
  font-size: 9.5pt;
  font-style: normal;
  font-weight: 700;
  color: #7a4a12;
}

/* ---------- Last page ---------- */
.sheet--back {
  padding: 12mm 15mm 15mm;
  display: flex;
  flex-direction: column;
  color: #fdf6e6;
  background:
    radial-gradient(90% 60% at 85% 8%, rgba(255, 214, 130, 0.24) 0%, rgba(255, 214, 130, 0) 60%),
    radial-gradient(70% 50% at 10% 92%, rgba(255, 180, 110, 0.16) 0%, rgba(255, 180, 110, 0) 70%),
    linear-gradient(165deg, #08231d 0%, #124436 40%, #1d5d49 70%, #a56a1e 128%);
}
.sheet--back::before {
  content: '';
  position: absolute;
  inset: 6mm;
  border: 0.55mm solid rgba(255, 214, 130, 0.55);
  border-radius: 4.5mm;
  pointer-events: none;
  z-index: 1;
}
.sheet--back::after {
  content: '';
  position: absolute;
  inset: 7.6mm;
  border: 0.25mm solid rgba(255, 214, 130, 0.3);
  border-radius: 3mm;
  pointer-events: none;
  z-index: 1;
}
.back__deco { position: absolute; inset: 0; width: 100%; height: 100%; pointer-events: none; }
.back__top { position: relative; z-index: 2; display: flex; align-items: baseline; justify-content: space-between; gap: 6mm; }
.back__brand { font-size: 19pt; font-weight: 700; color: #fff3d0; text-shadow: 0 1mm 3mm rgba(0, 0, 0, 0.3); }
.back__sub { font-size: 9.5pt; font-style: italic; letter-spacing: 1pt; color: #ffd98a; }
.back__art {
  position: relative;
  z-index: 2;
  flex: 0 0 auto;
  height: 46mm;
  margin: 2mm 0 4.5mm;
  display: flex;
  align-items: center;
  justify-content: center;
}
.back__art .art-frame { height: 100%; width: 100%; }
.back__card {
  position: relative;
  z-index: 2;
  flex: 1 1 auto;
  min-height: 0;
  overflow: hidden;
  padding: 5.5mm 8mm 6mm;
  border-radius: 5mm;
  border: 0.5mm solid rgba(255, 214, 130, 0.72);
  background: linear-gradient(180deg, rgba(255, 251, 241, 0.98), rgba(255, 244, 222, 0.97));
  box-shadow: 0 3mm 10mm rgba(0, 0, 0, 0.28);
  color: #1c2a26;
  text-align: center;
}
.back__ornament {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 3mm;
  margin-bottom: 1.6mm;
  color: #b97a22;
  font-size: 9pt;
}
.back__ornament span {
  display: block;
  width: 26mm;
  height: 0.3mm;
  background: linear-gradient(90deg, rgba(201, 163, 90, 0), #c9a35a, rgba(201, 163, 90, 0));
}
.back__kicker {
  margin: 0 0 0.8mm;
  color: #b97a22;
  font-size: 8pt;
  font-weight: 800;
  letter-spacing: 1.6pt;
  text-transform: uppercase;
}
.back__title { margin: 0 0 2.8mm; font-size: 20pt; font-weight: 700; line-height: 1.2; color: #0e3b2e; text-align: center; }
.back__verse {
  margin: 0 auto 2.8mm;
  padding: 2.4mm 5mm;
  max-width: 150mm;
  border-left: 0.7mm solid #b97a22;
  border-right: 0.7mm solid #b97a22;
  border-radius: 2mm;
  background: #fbf4e3;
  color: #4c3a1a;
  font-size: 10.5pt;
  font-style: italic;
  font-weight: 600;
  line-height: 1.45;
  text-align: center;
}
.back__verse p { margin: 0; text-align: center; }
.back__verse cite { display: block; margin-top: 1mm; font-size: 9pt; font-style: normal; font-weight: 700; color: #7a4a12; }
.back__message { margin: 0 0 2.4mm; font-size: 10pt; line-height: 1.55; text-align: justify; text-justify: inter-word; }
.back__address {
  margin: 0 auto 4mm;
  max-width: 140mm;
  font-size: 11pt;
  font-weight: 600;
  line-height: 1.55;
  color: #33423b;
  text-align: center;
}
.back__rows { display: flex; flex-direction: column; gap: 2.2mm; margin: 3mm 0 4mm; }
.back__row {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 3mm;
  flex-wrap: wrap;
}
.back__row span {
  display: inline-block;
  min-width: 26mm;
  padding: 0.8mm 2.6mm;
  border-radius: 999px;
  background: #0e3b2e;
  color: #fff6df;
  font-size: 8pt;
  font-weight: 800;
  letter-spacing: 0.8pt;
  text-transform: uppercase;
}
.back__row strong { font-size: 11pt; font-weight: 700; color: #1c2a26; overflow-wrap: anywhere; }
.back__publisher {
  padding: 2.6mm 5mm;
  border-radius: 3.2mm;
  border: 0.35mm solid #e2d3b2;
  background: #fbf4e3;
  color: #4c3a1a;
}
.back__publisher span {
  display: block;
  color: #8a5a22;
  font-size: 8pt;
  font-weight: 800;
  letter-spacing: 1pt;
  text-transform: uppercase;
}
.back__publisher strong { display: block; margin-top: 0.6mm; font-size: 10.5pt; line-height: 1.42; }
.back__legal {
  position: relative;
  z-index: 2;
  margin: 3.5mm 2mm 0;
  text-align: center;
  font-size: 6.4pt;
  line-height: 1.5;
  color: rgba(255, 247, 230, 0.78);
}
.back__foot {
  position: absolute;
  left: 16mm;
  right: 16mm;
  bottom: 7mm;
  z-index: 2;
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding-top: 2.4mm;
  border-top: 0.35mm solid rgba(255, 230, 180, 0.35);
  color: #ffe6b8;
  font-size: 8pt;
  letter-spacing: 0.6pt;
}
.back__pill { background: #fff5dd; color: #0e3b2e; border-color: #fff5dd; }

/* Center-aligned text stays centered. Every other paragraph is justified. */
.cover__quote,
.cover__verse p,
.editor__quote,
.editor__quote p,
.back__title,
.back__address,
.back__legal,
.back__verse,
.back__verse p {
  text-align: center;
}
CSS;
    }

    private function script(): string
    {
        return <<<'JS'
(function () {
  function fits(el) { return el.scrollHeight <= el.clientHeight + 1; }

  function cloneSheet(sheet) {
    var clone = sheet.cloneNode(true);
    var flow = clone.querySelector('[data-flow]');
    if (flow) flow.innerHTML = '';
    sheet.parentNode.insertBefore(clone, sheet.nextSibling);
    return clone;
  }

  function splitTextBlock(block, state) {
    var target = block.tagName === 'P' ? block : block.querySelector('.para');
    if (!target) return;
    var words = (target.textContent || '').trim().split(/\s+/);
    if (words.length < 2) return;
    var lo = 1;
    var hi = words.length - 1;
    var best = 0;
    while (lo <= hi) {
      var mid = (lo + hi) >> 1;
      target.textContent = words.slice(0, mid).join(' ');
      if (fits(state.flow)) { best = mid; lo = mid + 1; } else { hi = mid - 1; }
    }
    if (best < 1) { target.textContent = words.join(' '); return; }
    target.textContent = words.slice(0, best).join(' ');
    var nextBlock;
    if (block.tagName === 'P') {
      nextBlock = document.createElement('p');
      nextBlock.className = block.className;
    } else {
      nextBlock = block.cloneNode(true);
      var label = nextBlock.querySelector('.prayer__label');
      if (label) label.remove();
    }
    var nextTarget = nextBlock.tagName === 'P' ? nextBlock : nextBlock.querySelector('.para');
    nextTarget.textContent = words.slice(best).join(' ');
    var nextSheet = cloneSheet(state.sheet);
    state.sheet = nextSheet;
    state.flow = nextSheet.querySelector('[data-flow]');
    place(nextBlock, state);
  }

  function place(block, state) {
    state.flow.appendChild(block);
    if (fits(state.flow)) return;
    if (state.flow.children.length > 1) {
      state.flow.removeChild(block);
      var nextSheet = cloneSheet(state.sheet);
      state.sheet = nextSheet;
      state.flow = nextSheet.querySelector('[data-flow]');
      state.flow.appendChild(block);
      if (fits(state.flow)) return;
    }
    splitTextBlock(block, state);
  }

  var flows = Array.prototype.slice.call(document.querySelectorAll('[data-flow]'));
  flows.forEach(function (flow) {
    var sheet = flow.closest('.sheet');
    if (sheet && sheet.classList.contains('sheet--devotion')) {
      // Keep the whole devotion together. Reduce type size and spacing in
      // measured steps until it fits this sheet; never add a devotion sequel.
      for (var density = 1; density <= 6 && !fits(flow); density++) {
        sheet.classList.add('devotion-fit-' + density);
      }
      return;
    }
    var state = { sheet: sheet, flow: flow };
    var blocks = Array.prototype.slice.call(flow.children);
    flow.innerHTML = '';
    blocks.forEach(function (block) { place(block, state); });
  });

  var sheets = Array.prototype.slice.call(document.querySelectorAll('.sheet'));

  // Add empty pages before the last page so the total page count can be
  // divided by 4 for printing, and the contact page stays the last page.
  var pad = (4 - (sheets.length % 4)) % 4;
  var lastSheet = sheets[sheets.length - 1];
  for (var i = 0; i < pad; i++) {
    var blank = document.createElement('div');
    blank.className = 'sheet sheet--blank';
    blank.setAttribute('aria-hidden', 'true');
    document.body.insertBefore(blank, lastSheet);
  }

  sheets = Array.prototype.slice.call(document.querySelectorAll('.sheet'));
  sheets.forEach(function (sheet, index) {
    Array.prototype.slice.call(sheet.querySelectorAll('[data-page]')).forEach(function (el) {
      el.textContent = String(index + 1);
    });
  });
})();
JS;
    }
}
