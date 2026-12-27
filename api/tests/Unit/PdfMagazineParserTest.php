<?php

namespace Tests\Unit;

use App\Services\Parsing\PdfMagazineParser;
use App\Support\Text;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class PdfMagazineParserTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function sampleText(): string
    {
        return <<<'TXT'
Published by: El-Shaddai Literature Ministries Trust.
Chennai - 600059, INDIA.
Honey Drops for every soul	December 20261

Honey Drops for every soul	December 20262
FROM THE EDITOR’S DESK
Dearly beloved,
Greetings in the name of our Lord Jesus Christ.
We have entered the Advent season.
                                                                                                            ....Contd (2)

Honey Drops for every soul	December 20263
Wishing you all a happy and Christ-centered Christmas.
Yours in His service,
Samuel Premraj and Manjula Premraj

Honey Drops for every soul	December 20264
Tuesday, December 01	Read: Matthew 2:1–12
GOD’S GREATEST GIFT TO THE WORLD: JESUS CHRIST
“Then they opened their treasures and presented Him with gifts of gold, frankincense
and myrrh.” — Matthew 2:11
The wise men gave Jesus three types of gifts. Gold is the symbol of royalty.
Frankincense is a symbol of deity.
Dear friends, we give gifts to everyone. Let us give ourselves to God.
Prayer: Dear Lord, as I enter into this Advent season, help me to worship You. Amen.

Honey Drops for every soul	December 20265
Wednesday, December 02	Read: Psalm 20:6-8
ON WHOM / ON WHAT DO YOU DEPEND?
"... ‘Not by might nor by power, but by my Spirit’ says the Lord Almighty." (Zechariah
4:6)
People depend on three things in this world.
PRAYER : Heavenly Father, let me depend on You every day. In Jesus’ name I pray. Amen.

Honey Drops for every soul	December 20266
TXT;
    }

    public function test_it_parses_devotions_and_the_editors_message(): void
    {
        $parser = new PdfMagazineParser(new Text());
        $result = $parser->parse($this->sampleText(), ['language' => 'en', 'month' => 12, 'year' => 2026]);

        $this->assertCount(2, $result['devotions']);
        $this->assertSame(['2026-12-01', '2026-12-02'], array_column($result['devotions'], 'date'));

        $first = $result['devotions'][0];
        $this->assertSame('Read: Matthew 2:1–12', $first['read_verse']);
        $this->assertSame('GOD’S GREATEST GIFT TO THE WORLD: JESUS CHRIST', $first['title']);
        $this->assertSame('“Then they opened their treasures and presented Him with gifts of gold, frankincense and myrrh.” — Matthew 2:11', $first['verse']);
        $this->assertCount(3, $first['blocks']);
        $this->assertSame('paragraph', $first['blocks'][0]['type']);
        $this->assertStringContainsString('Gold is the symbol of royalty.', $first['blocks'][0]['body']);
        $this->assertStringStartsWith('Dear friends,', $first['blocks'][1]['body']);
        $this->assertSame('prayer', $first['blocks'][2]['type']);
        $this->assertStringContainsString('Amen.', $first['blocks'][2]['body']);

        $second = $result['devotions'][1];
        $this->assertSame('ON WHOM / ON WHAT DO YOU DEPEND?', $second['title']);
        $this->assertStringContainsString('(Zechariah 4:6)', $second['verse']);
        $this->assertCount(2, $second['blocks']);
        $this->assertSame('prayer', $second['blocks'][1]['type']);
        $this->assertStringNotContainsString('PRAYER', $second['blocks'][1]['body']);

        foreach ($result['devotions'] as $devotion) {
            foreach ($devotion['blocks'] as $block) {
                $this->assertStringNotContainsString('Honey Drops for every soul', $block['body']);
            }
        }

        $this->assertNotNull($result['editors_message']);
        $this->assertSame('DEC2026', $result['editors_message']['month_year']);
        $this->assertStringContainsString('Dearly beloved,', $result['editors_message']['content']);
        $this->assertStringContainsString('Yours in His service,', $result['editors_message']['content']);
        $this->assertStringNotContainsString('Contd', $result['editors_message']['content']);

        $this->assertNotEmpty($result['warnings']);
    }

    public function test_year_comes_from_context_or_current_year_with_a_warning(): void
    {
        Carbon::setTestNow('2026-12-25 06:00:00');
        $parser = new PdfMagazineParser(new Text());

        $withoutYear = $parser->parse($this->sampleText(), ['month' => 12]);
        $this->assertSame('2026-12-01', $withoutYear['devotions'][0]['date']);
        $this->assertStringContainsString('The year was not found', implode(' ', $withoutYear['warnings']));

        $otherYear = $parser->parse($this->sampleText(), ['year' => 2025]);
        $this->assertSame('2025-12-01', $otherYear['devotions'][0]['date']);
    }

    public function test_it_parses_a_tamil_layout_and_keeps_the_language(): void
    {
        $text = <<<'TXT'
தெளிேதன் துளிகள்  3  டிசம்பர் 2026
ெசவ்வாய், டிசம்பர் 01     வாச க்க: மத்ேதயு 2:1–12

உலக ற்கு ேதவன் அளித்த மிகப்ெபரிய ெவகுமத : இேயசு

க ற ஸ்து

"தங்கள் ெபாக்கஷங்கைளத் தறந்து ைவத்தார்கள்."

(மத்ேதயு 2:11)

சாஸ்த ரிகள் இேயசுவுக்குப் ெபான், தூபவர்க்கம் ஆகிய மூன்று காணிக்கைகளைக் ெகாடுத்தார்கள்.

அன்பானவர்கேள, நாம் எல்லாருக்கும் பரிசுகளைக் ெகாடுக்க ேறாம்.

ெஜபம்: அன்ப ன் ஆண்டவேர, ஆமென்.

புதன், டிசம்பர் 02     வாச க்க: சங்கீதம் 20: 6-8

யார் மீது அல்லது எதன் மீது சார்ந்த ருக்க றீர்கள்?

"பலத்தினாலும் அல்ல" (சகரியா 4:6)

இந்த உலகத்த ன் மக்கள் மூன்று காரியங்கைளச் சார்ந்த ருக்க றார்கள்.

ெஜபம்: கர்த்தாேவ, எங்கைள வழிநடத்தும். ஆெமன்.
TXT;

        $parser = new PdfMagazineParser(new Text());
        $result = $parser->parse($text, ['language' => 'ta', 'month' => 12, 'year' => 2026]);

        $this->assertCount(2, $result['devotions']);
        $this->assertSame(['2026-12-01', '2026-12-02'], array_column($result['devotions'], 'date'));
        $this->assertSame(['ta', 'ta'], array_column($result['devotions'], 'language'));

        $first = $result['devotions'][0];
        $this->assertSame('மத்ேதயு 2:1–12', $first['read_verse']);
        $this->assertStringContainsString('ேதவன்', $first['title']);
        $this->assertSame('"தங்கள் ெபாக்கஷங்கைளத் தறந்து ைவத்தார்கள்." (மத்ேதயு 2:11)', $first['verse']);
        $this->assertSame('prayer', end($first['blocks'])['type']);
        $this->assertStringNotContainsString('ெஜபம்', end($first['blocks'])['body']);
        $this->assertStringNotContainsString('தெளிேதன் துளிகள்', json_encode($result['devotions'], JSON_UNESCAPED_UNICODE));
    }

    public function test_unreadable_telugu_font_gives_a_clear_warning(): void
    {
        $parser = new PdfMagazineParser(new Text());
        $result = $parser->parse("Some unrelated text.\nHoney Drops for every soul\tDecember 20261", ['language' => 'te', 'month' => 12, 'year' => 2026]);

        $this->assertSame([], $result['devotions']);
        $this->assertStringContainsString('not readable as Telugu', implode(' ', $result['warnings']));
    }

    public function test_text_without_devotion_headings_returns_a_clear_warning(): void
    {
        $parser = new PdfMagazineParser(new Text());
        $result = $parser->parse("Some unrelated text.\nHoney Drops for every soul\tDecember 20261", []);

        $this->assertSame([], $result['devotions']);
        $this->assertNull($result['editors_message']);
        $this->assertStringContainsString('No devotion headings were found', implode(' ', $result['warnings']));
    }
}
