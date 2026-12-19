<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Feed;
use NERDZ\Core\Utils;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FeedTest extends TestCase
{
    public static function excerpts(): array
    {
        $long = implode(' ', array_map(fn ($i) => "w$i", range(1, 45)));

        return [
            'short text, no ellipsis' => ['hello <b>world</b>', 'hello world'],
            'line breaks are spaces' => ['one<br />two<br>three', 'one two three'],
            'cut after 40 words' => [$long, implode(' ', array_map(fn ($i) => "w$i", range(1, 40))).'...'],
            // the cut fell inside this tag: "..." became an attribute name and the minifier threw
            'a tag across the cut' => [
                str_repeat('word ', 39).'<a href="https://example.com" target="_blank" rel="nofollow">link</a> after',
                trim(str_repeat('word ', 39)).' link...',
            ],
            'entities decoded, then escaped for XML' => ['a &amp; b &lt;c&gt; &quot;d&quot; &#039;e&#039; &nbsp;f', 'a &amp; b &lt;c&gt; &quot;d&quot; &apos;e&apos; f'],
            'no CDATA end' => ['x ]]&gt; y', 'x ]]&gt; y'],
            'characters XML forbids are dropped' => ["a\x01b\x1Fc", 'abc'],
            'invalid UTF-8' => ["ok \xC3\x28 ok", 'ok ?( ok'],
            'only an image' => ['<img src="https://example.com/a.png" alt="">', ''],
        ];
    }

    #[DataProvider('excerpts')]
    public function testExcerpt(string $html, string $expected): void
    {
        $this->assertSame($expected, Feed::excerpt($html));
    }

    #[DataProvider('excerpts')]
    public function testExcerptIsValidInXml(string $html, string $expected): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><item><description>'.Feed::excerpt($html).'</description></item>';
        $this->assertTrue(new \DOMDocument()->loadXML($xml), $xml);
    }

    public function testMinifyHTMLFallsBackOnWhatItCantHandle(): void
    {
        // the input of the production crash (feed.php, 2026-12-19): an attribute named "..."
        $html = '<div><a href="https://example.com"...</div>';
        $this->assertSame($html, Utils::minifyHTML($html));
        $this->assertSame('<p>a <b>b</b>', Utils::minifyHTML("<p>a    <b>b</b></p>"));
    }
}
