<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Camo;
use NERDZ\Tools\Markdown\Legacy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Legacy::bbcode, the HTML of every post and comment before Markdown, that the converter
 * reads. Its input is what the site stored: the user's text through htmlspecialchars.
 */
require_once dirname(__DIR__).'/tools/markdown/Legacy.php';

final class LegacyBbcodeTest extends TestCase
{
    private static function html(string $text, bool $truncate = false): string
    {
        return new Legacy()->bbcode(htmlspecialchars($text, ENT_QUOTES, 'UTF-8'), $truncate);
    }

    /** The tags and attributes the output may hold come from bbcode(), never from the text. */
    public static function hostile(): array
    {
        return [
            'script' => ['<script>alert(1)</script>'],
            'url, javascript:' => ['[url=javascript:alert(1)]x[/url]'],
            'url, javascript: in the body' => ['[url]javascript:alert(1)[/url]'],
            'url, quote closing href' => ['[url=http://e.com/" onmouseover="alert(1)]x[/url]'],
            'url, quoted form' => ['[url="http://e.com/"onmouseover="alert(1)"]x[/url]'],
            'img, quote closing src' => ['[img]http://e.com/a.png" onerror="alert(1)[/img]'],
            'img, javascript:' => ['[img]javascript:alert(1)[/img]'],
            'code, language closing class' => ['[code=x" onmouseover="alert(1)]abc[/code]'],
            'c, language closing title' => ['[c=x" onmouseover="alert(1)]abc[/c]'],
            'twitter' => ['[twitter]x" onload="alert(1)[/twitter]'],
            'music' => ['[music]https://e.com/a.mp3" onplay="alert(1)[/music]'],
            'video' => ['[video]https://evil.example/" onload="alert(1)[/video]'],
            'gist' => ['[gist]a" onclick="alert(1)[/gist]'],
            'user' => ['[user]<img src=x onerror=alert(1)>[/user]'],
            'wiki' => ['[wiki=en]"><script>alert(1)</script>[/wiki]'],
            'quote name' => ['[quote=<b onclick="alert(1)">x</b>]y[/quote]'],
            'spoiler title' => ['[spoiler=<script>alert(1)</script>]y[/spoiler]'],
            'math' => ['[m]<script>alert(1)</script>[/m]'],
            'list item' => ['[list][*]<script>alert(1)</script>[/list]'],
            'placeholder characters' => ["[url=http://e.com/\x1A0\x1A]x[/url] \x1B0\x1B [code=php]a[/code]"],
        ];
    }

    #[DataProvider('hostile')]
    public function testTheTextAddsNoMarkup(string $text): void
    {
        foreach ([false, true] as $truncate) {
            $html = self::html($text, $truncate);
            $this->assertStringNotContainsStringIgnoringCase('<script', $html);
            $this->assertStringNotContainsStringIgnoringCase('javascript:', $html);
            $this->assertDoesNotMatchRegularExpression('#\son(?:mouseover|error|load|play|click)="alert#i', $html);
            $this->assertDoesNotMatchRegularExpression('#<(?!/?(?:a|b|br|span|div|code|img|iframe|audio|video|ul|ol|li|del|u|hr|blockquote)\b)[a-z]#i', $html);
            $this->assertStringNotContainsString(Legacy::CODE_MARK, $html);
            $this->assertStringNotContainsString(Legacy::MATH_MARK, $html);
        }
    }

    public function testPlainTextStaysEscaped(): void
    {
        $this->assertSame('&lt;b&gt; &amp; &quot;q&quot; &#039;s', self::html('<b> & "q" \'s'));
    }

    public function testNewlinesAreLineBreaks(): void
    {
        $this->assertSame('a<br />b', self::html("a\nb"));
    }

    public function testAnOutsideLinkGoesThroughOutPhpSigned(): void
    {
        $url = 'http://e.com/a?b=1&c=2';
        $this->assertSame(
            '<a href="/out.php?url='.urlencode($url).'&amp;hmac='.hash_hmac('sha1', $url, Site::CAMO_KEY).'" onclick="window.open(this.href); return false">x</a>',
            self::html("[url={$url}]x[/url]"),
        );
        $this->assertStringContainsString('/out.php?url='.urlencode($url).'&amp;', self::html("[url=\"{$url}\"]x[/url]"));
        $this->assertStringContainsString('/out.php?url='.urlencode($url).'&amp;', self::html("[url]{$url}[/url]"));
    }

    public function testALinkWithoutSchemeGetsHttp(): void
    {
        $this->assertStringContainsString('/out.php?url='.urlencode('http://e.com/x'), self::html('[url]e.com/x[/url]'));
    }

    public function testALinkToTheSiteIsDirect(): void
    {
        $this->assertSame(
            '<a href="https://www.'.Site::HOST.'/foo?a=1&amp;b=2" onclick="window.open(this.href); return false">x</a>',
            self::html('[url=https://www.'.Site::HOST.'/foo?a=1&b=2]x[/url]'),
        );
    }

    public function testALinkToAHostEndingLikeTheSiteGoesThroughOutPhp(): void
    {
        // evilnerdz.test ends with nerdz.test, the domain of the site, without being one of its hosts
        $url = 'http://evil'.Site::HOST.'/x';
        $this->assertStringContainsString('/out.php?url='.urlencode($url).'&amp;', self::html("[url]{$url}[/url]"));
    }

    public function testAnInvalidLinkIsSaidSo(): void
    {
        $this->assertSame('<b>The URL format is incorrect</b>', self::html('[url=javascript:alert(1)]x[/url]'));
    }

    public function testAnOutsideImageGoesThroughCamo(): void
    {
        $url = 'http://e.com/a.png?x=1&y=2';
        $this->assertSame(
            '<img src="'.htmlspecialchars(Camo::url($url, Site::MEDIA_HOST, Site::CAMO_KEY)).'" alt="" style="max-width: 79%; max-height: 89%" onerror="N.imgErr(this)" />',
            self::html("[img]{$url}[/img]"),
        );
    }

    public function testAnImageOfATrustedHostIsDirectAndHttps(): void
    {
        $this->assertStringContainsString('<img src="https://i.imgur.com/a.png"', self::html('[img]http://i.imgur.com/a.png[/img]'));
    }

    public function testAnInvalidImageIsThePlaceholder(): void
    {
        $this->assertStringContainsString('src="https://'.Site::STATIC_HOST.'/static/images/invalidImgUrl.php"', self::html('[img]not a url[/img]'));
    }

    public function testATruncatedImageIsAFrameToExpand(): void
    {
        $html = self::html('[img]http://i.imgur.com/a.png[/img]', true);
        $this->assertStringContainsString('class="img_frame"', $html);
        $this->assertStringContainsString('<img src="https://i.imgur.com/a.png" alt="" onload="N.imgLoad(this)"', $html);
    }

    public static function formatting(): array
    {
        return [
            'bold' => ['[b]x[/b]', '<span style="font-weight:bold">x</span>'],
            'italic' => ['[i]x[/i]', '<span style="font-style:italic">x</span>'],
            'cur' => ['[cur]x[/cur]', '<span style="font-style:italic">x</span>'],
            'underline' => ['[u]x[/u]', '<u>x</u>'],
            'del' => ['[del]x[/del]', '<del>x</del>'],
            'small' => ['[small]x[/small]', '<span style="font-size:7pt">x</span>'],
            'big' => ['[big]x[/big]', '<span style="font-size:14pt">x</span>'],
            'hr' => ['[hr]', '<hr style="clear:both" />'],
            'wat' => ['[wat]', '<span style="font-size:22pt">WAT</span>'],
            'case insensitive' => ['[B]x[/b]', '<span style="font-weight:bold">x</span>'],
            'nested' => ['[b][i]x[/i][/b]', '<span style="font-weight:bold"><span style="font-style:italic">x</span></span>'],
            'unclosed stays text' => ['[b]x', '[b]x'],
            'user' => ['[user]O\'Brien[/user]', '<a href="/O%27Brien.">O&#039;Brien</a>'],
            'project' => ['[project]My Proj[/project]', '<a href="/My+Proj:">My Proj</a>'],
            'wiki' => ['[wiki=en]Foo bar[/wiki]', '<a href="https://en.wikipedia.org/wiki/Foo_bar" onclick="window.open(this.href); return false">Foo bar @Wikipedia - en</a>'],
            'gist' => ['[gist]abc123[/gist]', '<div class="gistLoad" data-id="abc123" id="gist-abc123">Loading...</div>'],
            'hashtag' => ['hi #nerdz', 'hi <a href="/search.php?q=%23nerdz">#nerdz</a>'],
            'a number is no hashtag' => ['#123 ', '#123 '],
        ];
    }

    #[DataProvider('formatting')]
    public function testFormatting(string $text, string $html): void
    {
        $this->assertSame($html, self::html($text));
    }

    public function testAHashtagInALinkIsNotALink(): void
    {
        $this->assertStringNotContainsString('search.php', self::html('[url=http://e.com/]#notag[/url]'));
    }

    public static function lists(): array
    {
        return [
            'items' => ['[list][*]a[*]b[/list]', '<ul><li>a</li><li>b</li></ul>'],
            // trim($s, '<br />') took the characters < b r / > off the items' ends: "rob" was "ro"
            'items ending or starting with b, r' => ['[list][*]bar[*]rob[*]bob[/list]', '<ul><li>bar</li><li>rob</li><li>bob</li></ul>'],
            'one per line' => ["[list]\n[*]one\n[*]two\n[/list]", '<ul><li>one</li><li>two</li></ul>'],
            'line breaks inside an item stay' => ["[list][*]a\nb[/list]", '<ul><li>a<br />b</li></ul>'],
            'type' => ['[list type="a"][*]x[/list]', '<ol type="a"><li>x</li></ol>'],
            'start' => ['[list start="-2"][*]x[/list]', '<ol start="-2"><li>x</li></ol>'],
            'start and type' => ['[list start="3" type="i"][*]x[/list]', '<ol start="3" type="i"><li>x</li></ol>'],
            'type and start' => ['[list type="1" start="3"][*]br[/list]', '<ol start="3" type="1"><li>br</li></ol>'],
            'no items stays text' => ['[list][*][/list]', '[list][*][/list]'],
        ];
    }

    #[DataProvider('lists')]
    public function testLists(string $text, string $html): void
    {
        $this->assertSame($html, self::html($text));
    }

    private static function quotes(string $html): array
    {
        preg_match_all('#<div class="quote">|<blockquote[^>]*>|</blockquote>|\[/?quote[^\]]*\]|<div style="font-weight: bold">([^<]*):</div>#', $html, $m);

        return array_map(fn ($tag) => preg_replace('#<blockquote[^>]*>#', '<blockquote>', $tag), $m[0]);
    }

    public function testAQuote(): void
    {
        $this->assertSame(['<div class="quote">', '<blockquote>', '</blockquote>'], self::quotes(self::html('[quote]a[/quote]')));
        $this->assertStringContainsString('<blockquote style="margin-left: 3%">a</blockquote>', self::html('[quote]a[/quote]'));
        $this->assertStringContainsString('<div style="font-weight: bold">bob:</div>', self::html('[quote=bob]a[/quote]'));
    }

    public static function nestedQuotes(): array
    {
        $open = ['<div class="quote">'];
        $bob = ['<div class="quote">', '<div style="font-weight: bold">bob:</div>'];

        return [
            // the named quote closed at the inner [/quote]: the rest stayed text
            'plain in named' => ['[quote=bob]a [quote]b[/quote] c[/quote]', [...$bob, '<blockquote>', ...$open, '<blockquote>', '</blockquote>', '</blockquote>']],
            'named in plain' => ['[quote]a [quote=bob]b[/quote] c[/quote]', [...$open, '<blockquote>', ...$bob, '<blockquote>', '</blockquote>', '</blockquote>']],
            'plain in plain' => ['[quote]a [quote]b[/quote] c[/quote]', [...$open, '<blockquote>', ...$open, '<blockquote>', '</blockquote>', '</blockquote>']],
            'two in a row' => ['[quote]a[/quote][quote=bob]b[/quote]', [...$open, '<blockquote>', '</blockquote>', ...$bob, '<blockquote>', '</blockquote>']],
            'unclosed stays text' => ['[quote]a', ['[quote]']],
        ];
    }

    #[DataProvider('nestedQuotes')]
    public function testNestedQuotes(string $text, array $structure): void
    {
        $this->assertSame($structure, self::quotes(self::html($text)));
    }

    public function testDeepQuotes(): void
    {
        $html = self::html(str_repeat('[quote]', 60).'x'.str_repeat('[/quote]', 60));
        $this->assertSame(60, substr_count($html, '<div class="quote">'));
        $this->assertStringNotContainsString('[quote', $html);
    }

    public function testALongQuote(): void
    {
        // a pattern of the first fix ran out of PCRE's JIT stack from about 10 KB on
        $html = self::html('[quote=bob]'.str_repeat("word [b]x[/b]\n", 15_000).'[/quote]');
        $this->assertStringStartsWith('<div class="quote">', $html);
        $this->assertSame(15_000, substr_count($html, '<span style="font-weight:bold">x</span>'));
    }

    public function testUnpairedQuoteTagsStay(): void
    {
        $this->assertStringStartsWith('[/quote] <div class="quote">', self::html('[/quote] [quote]a[/quote]'));
        $this->assertSame('[quote=]a[/quote]', self::html('[quote=]a[/quote]'));
        $this->assertSame('[quote][/quote]', self::html('[quote][/quote]'));
    }

    public function testCodeIsNotParsed(): void
    {
        $html = self::html('[code=php]<?php echo "[b]x[/b]";'."\n".'?>[/code]');
        $this->assertStringContainsString('<code class="prettyprint lang-php"', $html);
        $this->assertStringContainsString('&lt;?php&nbsp;echo&nbsp;&quot;[b]x[/b]&quot;;<br />?&gt;</code>', $html);
        $this->assertStringContainsString('<div class="nerdz-code-title">php:</div>', $html);
    }

    public function testShortCode(): void
    {
        $this->assertSame(
            '<span class="nerdz-code-wrapper" title="js"><code class="prettyprint lang-js" style="border:0px; word-wrap: break-word">a&nbsp;&nbsp;[b]b[/b]</code></span>',
            self::html('[c=js]a  [b]b[/b][/c]'),
        );
    }

    public function testCodeOfAPostLinksItsTextVersion(): void
    {
        // (a code block needs two characters at least)
        $html = new Legacy()->bbcode('[code=php]x = 1[/code][code=js]y();[/code]', null, 'g', 7, 42);
        $this->assertStringContainsString('href="/getcode.php?gid=42&amp;pid=7&amp;ncode=1"', $html);
        $this->assertStringContainsString('href="/getcode.php?gid=42&amp;pid=7&amp;ncode=2"', $html);
    }

    public function testMathIsLeftToMathJax(): void
    {
        $this->assertSame('[m]a &lt; b [b]x[/b][/m]', self::html('[m]a < b [b]x[/b][/m]'));
        $this->assertSame('[math]x^2[/math]', self::html('[math]x^2[/math]'));
    }

    public function testVideo(): void
    {
        $this->assertStringContainsString('src="https://www.youtube.com/embed/dQw4w9WgXcQ?wmode=opaque"', self::html('[video]https://www.youtube.com/watch?v=dQw4w9WgXcQ[/video]'));
        $this->assertStringContainsString('src="https://player.vimeo.com/video/76979871?', self::html('[video]https://vimeo.com/76979871[/video]'));
        $this->assertStringContainsString('<video src="https://i.imgur.com/abc.webm" controls>', self::html('[video]https://i.imgur.com/abc.gifv[/video]'));
        $this->assertStringContainsString('<a class="yt_frame" data-vid="dQw4w9WgXcQ" data-host="youtube">', self::html('[yt]https://youtu.be/dQw4w9WgXcQ[/yt]', true));
        $this->assertSame('[video]https://example.com/v[/video]', self::html('[video]https://example.com/v[/video]'));
    }

    public function testMusic(): void
    {
        $this->assertSame('<iframe src="https://embed.spotify.com/?uri=spotify:track:abc123" width="300" height="80" frameborder="0" allowtransparency="true"></iframe>', self::html('[music]https://open.spotify.com/track/abc123[/music]'));
        $this->assertStringContainsString('src="https://w.soundcloud.com/player/?url='.rawurlencode('https://soundcloud.com/a/b').'"', self::html('[music]https://soundcloud.com/a/b[/music]'));
        $this->assertSame('<audio preload="none" controls src="https://e.com/a.mp3"></audio>', self::html('[music]https://e.com/a.mp3[/music]'));
        $this->assertSame('[music]not a url[/music]', self::html('[music]not a url[/music]'));
    }

    public function testTwitter(): void
    {
        $this->assertMatchesRegularExpression('#^<img data-id="123" data-uuid="\d+" src="data:image/gif;base64,[^"]+" onload="N.loadTweet\(this\)">$#', self::html('[twitter]123[/twitter]'));
        $this->assertSame('[twitter]nope[/twitter]', self::html('[twitter]nope[/twitter]'));
    }

    public function testSpoiler(): void
    {
        $html = self::html('[spoiler=Title]boo[/spoiler]');
        $this->assertStringContainsString('<span style="font-weight: bold; cursor:pointer">Title:</span>', $html);
        $this->assertStringContainsString('overflow:hidden">boo</div>', $html);
        $this->assertStringContainsString('cursor:pointer">SPOILER:</span>', self::html('[spoiler]boo[/spoiler]'));
    }

    public function testCommentQuote(): void
    {
        $this->assertSame('<div class="qu_main"><div class="qu_user">bob</div>hi</div>', self::html('[commentquote=bob]hi[/commentquote]'));
    }
}
