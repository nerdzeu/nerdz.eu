<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Markdown;
use NERDZ\Core\Notification;
use NERDZ\Core\Reactions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Markdown::render, the HTML of every post and comment. Its input is the text as the user
 * wrote it, stored unescaped: the renderer is the only thing between it and the page.
 */
final class MarkdownTest extends TestCase
{
    /** The tags and the attributes the output may hold: what the renderer writes itself. */
    private const array TAGS = ['a', 'b', 'i', 'u', 'del', 'small', 'big', 'strong', 'em', 'p', 'br', 'span', 'div', 'code', 'pre',
        'img', 'iframe', 'video', 'source', 'audio', 'ul', 'ol', 'li', 'hr', 'blockquote', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'table', 'thead', 'tbody', 'tr', 'th', 'td', 'html', 'head', 'body'];

    /** The handlers the renderer writes; any other on… attribute came from the text. */
    private const array HANDLERS = ["this.style.width='560px'", 'N.imgErr(this)', 'N.imgLoad(this)', "$(this).toggleClass('img_frame-extended'); return false;", 'window.open(this.href); return false', 'N.loadTweet(this)', 'gistLoad(this)',
        "var c = $(this).children('div'); c.toggle('fast'); c.on('click',function(e) {e.stopPropagation();});"];

    public static function hostile(): array
    {
        return [
            'script' => ['<script>alert(1)</script>'],
            'script, own line' => ["x\n\n<script>alert(1)</script>\n\ny"],
            'html block' => ["<div onclick=\"alert(1)\">\nx\n</div>"],
            'allowed tag with attributes' => ['<b onclick="alert(1)">x</b> <small style="x">y</small>'],
            'img tag' => ['<img src=x onerror=alert(1)>'],
            'link, javascript:' => ['[x](javascript:alert(1))'],
            'link, javascript: entities' => ['[x](&#106;avascript:alert(1))'],
            'link, data:' => ['[x](data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==)'],
            'link, vbscript:' => ['[x](vbscript:msgbox)'],
            'link, protocol-relative' => ['[x](//evil.example/a)'],
            'autolink, javascript:' => ['<javascript:alert(1)>'],
            'link, title closing the attribute' => ['[x](http://e.com/ "a\" onmouseover=\"alert(1)")'],
            'link, quote in the url' => ['[x](<http://e.com/" onmouseover="alert(1)>)'],
            'image, javascript:' => ['![x](javascript:alert(1))'],
            'image, quote in the url' => ['![x" onerror="alert(1)](<http://e.com/a.png" onerror="alert(1)>)'],
            'reference link' => ["[x][r]\n\n[r]: javascript:alert(1)"],
            'code language' => ["```x\" onmouseover=\"alert(1)\nabc\n```"],
            'code language, tag' => ["```<script>alert(1)</script>\nabc\n```"],
            'inline code' => ['`<script>alert(1)</script>`'],
            'user' => ['[user]<img src=x onerror=alert(1)>[/user]'],
            'user, quote' => ['[user]a" onmouseover="alert(1)[/user]'],
            'project' => ['[project]"><script>alert(1)</script>[/project]'],
            'hashtag' => ['#a"onmouseover="alert(1)'],
            'math' => ['[m]<script>alert(1)</script>[/m]'],
            'spoiler title' => ["[spoiler=<script>alert(1)</script>]\ny\n[/spoiler]"],
            'spoiler title, markdown' => ["[spoiler=[x](javascript:alert(1))]\ny\n[/spoiler]"],
            'comment quote header' => ["[commentquote=<img src=x onerror=alert(1)>]\ny\n[/commentquote]"],
            'comment quote, unclosed' => ["[commentquote=x]\n<script>alert(1)</script>"],
            'embed, quote in the id' => ['https://www.youtube.com/watch?v=a"onload="alert(1)'],
            'embed, unknown site' => ['https://evil.example/watch?v=x'],
            'embed, lookalike host' => ['https://www.youtube.com.evil.example/watch?v=abc'],
            'media video, quote in the id' => ['https://i.nerdz.test/ab"c1234.webm'],
            'media video, lookalike host' => ['https://i.nerdz.test.evil.example/abc1234.webm'],
            'media video, more path' => ['https://i.nerdz.test/abc1234.webm/x" onload="alert(1)'],
            'video file, quote in the path' => ['https://evil.example/a"onerror="alert(1).mp4'],
            'video file, quote in the query' => ['https://evil.example/a.mp4?"onerror="alert(1)'],
            'video file, tag' => ['https://evil.example/<script>alert(1)</script>.mp4'],
            'table' => ["|<script>alert(1)</script>|\n|-|\n|x|"],
            'entities' => ['&lt;script&gt;alert(1)&lt;/script&gt; &#60;script&#62;'],
            'nesting' => [str_repeat('> ', 500).'<script>alert(1)</script>'],
            'nested quotes' => [str_repeat("[commentquote=x]\n", 200).'<script>alert(1)</script>'],
        ];
    }

    #[DataProvider('hostile')]
    public function testTheTextAddsNoMarkup(string $text): void
    {
        foreach ([false, true] as $truncate) {
            $html = Markdown::render($text, $truncate);
            $doc = \Dom\HTMLDocument::createFromString('<!DOCTYPE html><body>'.$html, LIBXML_NOERROR);
            foreach ($doc->getElementsByTagName('*') as $element) {
                $tag = strtolower($element->localName);
                $this->assertContains($tag, self::TAGS, "<{$tag}> in {$html}");
                foreach ($element->attributes as $attribute) {
                    $name = strtolower($attribute->name);
                    if (str_starts_with($name, 'on')) {
                        $this->assertContains($attribute->value, self::HANDLERS, "{$name} in {$html}");
                    }
                    if (in_array($name, ['href', 'src'], true)) {
                        $this->assertMatchesRegularExpression('#^(?:/(?!/)|https://|mailto:|data:image/gif;base64,R0lGOD)#i', $attribute->value, "{$name} in {$html}");
                    }
                }
                if ($tag === 'iframe') {
                    $this->assertMatchesRegularExpression('#^https://(?:www\.youtube-nocookie\.com|player\.vimeo\.com|www\.dailymotion\.com|www\.facebook\.com|open\.spotify\.com|w\.soundcloud\.com|widget\.deezer\.com)/#', $element->getAttribute('src'));
                }
            }
        }
    }

    public function testInlineReactions(): void
    {
        Reactions::files(['nessy' => 'aB3xK9q', 'party_cat' => 'reaction-party_cat', '30' => 'x']);
        $base = Site::MEDIA_URL.'/aB3xK9q';
        $image = '<picture><source media="(prefers-reduced-motion: reduce)" srcset="'.$base.'.thumb.webp">'
            .'<img class="reaction-inline" src="'.$base.'.webp" alt=":nessy:" title=":nessy:" loading="lazy"></picture>';
        foreach ([false, true] as $truncate) {
            $this->assertSame("<p>look {$image}, <strong>{$image}</strong></p>\n", Markdown::render('look :nessy:, **:nessy:**', $truncate));
            $this->assertSame("<p>{$image}{$image}</p>\n", Markdown::render(':nessy::nessy:', $truncate));
            $this->assertStringContainsString('party_cat.webp', Markdown::render(':party_cat:', $truncate));
        }
        // not a name, part of a word or of a time, code: as written
        foreach ([':unknown:', 'a:nessy:', ':nessy:a', ':Nessy:', '10:30:45', ': nessy:'] as $text) {
            $this->assertSame("<p>{$text}</p>\n", Markdown::render($text));
        }
        $this->assertStringContainsString('>:nessy:<', Markdown::render('`:nessy:`'));
        // the plain text of a notification keeps the name
        $this->assertSame('look :nessy: :party_cat:', trim(Markdown::plain('look :nessy: **:party_cat:**')));
    }

    public function testFormatting(): void
    {
        $this->assertSame(
            "<p><strong>b</strong> <em>i</em> <del>s</del> <u>u</u> <small>sm</small> <span style=\"font-size: larger\">bg</span><br />\nnext</p>\n",
            Markdown::render("**b** *i* ~~s~~ <u>u</u> <small>sm</small> <big>bg</big>\nnext")
        );
        // a tag without its pair is text
        $this->assertSame("<p>&lt;u&gt;x</p>\n", Markdown::render('<u>x'));
    }

    public function testNoLinkDisappears(): void
    {
        $url = 'https://www.piedini.net';
        $out = '/out.php?url='.urlencode($url).'&amp;hmac='.hash_hmac('sha1', $url, Site::CAMO_KEY);
        // empty: the address is the text; www.… is a site
        $this->assertSame("<p><a href=\"{$out}\" target=\"_blank\" rel=\"nofollow noopener\">www.piedini.net</a></p>\n", Markdown::render('[](www.piedini.net)'));
        $this->assertStringContainsString('>piedini</a>', Markdown::render('[piedini](www.piedini.net)'));
        // no link, but the text written stays
        $this->assertSame("<p>javascript:alert(1)</p>\n", Markdown::render('[](javascript:alert(1))'));
        $this->assertSame("<p>x</p>\n", Markdown::render('[x](javascript:alert(1))'));
        // a linked image stays an image
        $this->assertStringContainsString('<img', Markdown::render('[![a](https://e.com/a.png)](https://e.com)'));
    }

    public function testOutsideLinksGoThroughOutPhpSigned(): void
    {
        $url = 'http://e.com/a?b=1&c=2';
        $html = Markdown::render("[x]({$url})");
        $this->assertStringContainsString('href="/out.php?url='.urlencode($url).'&amp;hmac='.hash_hmac('sha1', $url, Site::CAMO_KEY).'"', $html);
        $this->assertStringContainsString('href="/search.php?q=%23php"', Markdown::render('#php'));
        $this->assertStringContainsString('href="/a."', Markdown::render('[x](/a.)'));
    }

    public function testAQuoteHasTheClassTheTemplatesStyle(): void
    {
        foreach ([false, true] as $truncate) {
            $this->assertSame("<blockquote class=\"quote\">\n<p>a<br />\nb</p>\n</blockquote>\n<p>c</p>\n", Markdown::render("> a\n> b\n\nc", $truncate));
        }
    }

    public function testOnlyTheImagesOfOtherSitesGoThroughTheProxy(): void
    {
        $own = 'https://'.Site::STATIC_HOST.'/static/images/N.png';
        $this->assertStringContainsString('src="'.$own.'"', Markdown::render("![N]({$own})"));
        $other = 'https://e.com/N.png';
        $this->assertStringNotContainsString('src="'.$other.'"', Markdown::render("![N]({$other})"));
        $this->assertStringNotContainsString('src="https://evil'.Site::STATIC_HOST, Markdown::render('![N](https://evil'.Site::STATIC_HOST.'/x.png)'));
    }

    public function testTheMediaHostIsServedAsItIs(): void
    {
        $image = Site::MEDIA_URL.'/aB3xK9q.webp';
        $this->assertStringContainsString('src="'.$image.'"', Markdown::render("![x]({$image})"));
        $this->assertStringContainsString('src="'.$image.'"', Markdown::render("![x]({$image})", true));
        // the host only, not a lookalike
        $this->assertStringNotContainsString('src="https://i.nerdz.test.evil.example/', Markdown::render('![x](https://i.nerdz.test.evil.example/a.webp)'));
    }

    public function testAVideoOfTheMediaHostIsPlayed(): void
    {
        $video = Site::MEDIA_URL.'/aB3xK9q.webm';
        $html = Markdown::render("look:\n\n{$video}\n\nnice");
        $this->assertStringContainsString('<video src="'.$video.'" poster="'.Site::MEDIA_URL.'/aB3xK9q.poster.webp" controls', $html);
        // compact: its thumbnail, that N.yt turns into the player
        $html = Markdown::render($video, true);
        $this->assertStringContainsString('data-vid="aB3xK9q" data-host="nerdz" data-base="'.Site::MEDIA_URL.'"', $html);
        $this->assertStringContainsString('src="'.Site::MEDIA_URL.'/aB3xK9q.thumb.webp"', $html);
        // only a link alone on its line, to a file of the media host
        $this->assertStringNotContainsString('<video', Markdown::render("see {$video}"));
        // the other files have no poster
        foreach (['https://e.com/aB3xK9q.webm', Site::MEDIA_URL.'/aB3xK9.webm', Site::MEDIA_URL.'/x/aB3xK9q.webm'] as $other) {
            $this->assertStringNotContainsString('poster=', Markdown::render($other), $other);
        }
    }

    public function testAVideoFileOfAnotherHostIsPlayed(): void
    {
        foreach (['https://files.example.com/pcb4l9.mp4', 'https://e.com/a/b.WEBM', 'https://e.com:8443/a.mov?x=1'] as $file) {
            foreach ([false, true] as $truncate) {
                $html = Markdown::render("look:\n\n{$file}\n\nnice", $truncate);
                // nothing is loaded before it is played
                $this->assertStringContainsString('<video src="'.$file.'" controls playsinline preload="none"', $html);
                // compact: small, it grows when it is played
                $this->assertStringContainsString($truncate ? ' onplay="this.style.width=\'560px\'" style="width:260px; aspect-ratio:auto 16/9;' : '"none" style="width:560px; aspect-ratio:auto 16/9;', $html);
            }
            $this->assertStringNotContainsString('<video', Markdown::render("see {$file}"));
        }
        $this->assertStringContainsString('src="https://e.com/a.mp4?x=1&amp;y=2"', Markdown::render('https://e.com/a.mp4?x=1&y=2'));
        foreach ([
            'http://e.com/a.mp4',
            'https://www.mov',
            'https://e.com/a.mp4/page',
            'https://e.com/?f=a.mp4',
            'https://user@e.com/a.mp4',
        ] as $other) {
            $this->assertStringNotContainsString('<video', Markdown::render($other), $other);
        }
    }

    public function testMentionsAndTagsAreNotParsedInCode(): void
    {
        $html = Markdown::render("`#tag [user]a[/user]`\n\n```\n#tag [user]a[/user]\n```");
        $this->assertStringNotContainsString('<a ', $html);
        $this->assertStringContainsString('href="/a."', Markdown::render('[user]a[/user]'));
        $this->assertStringContainsString('href="/b%26c:"', Markdown::render('[project]b&c[/project]'));
    }

    public function testOnlyALinkAloneOnItsLineToAKnownSiteIsEmbedded(): void
    {
        $this->assertStringContainsString('<iframe', Markdown::render('https://www.youtube.com/watch?v=dQw4w9WgXcQ'));
        $this->assertStringNotContainsString('<iframe', Markdown::render('see https://www.youtube.com/watch?v=dQw4w9WgXcQ'));
        $this->assertStringNotContainsString('<iframe', Markdown::render('https://evil.example/watch?v=dQw4w9WgXcQ'));
        $this->assertStringNotContainsString('<iframe', Markdown::render('`https://www.youtube.com/watch?v=dQw4w9WgXcQ`'));
    }

    public function testCodeBlocksAreNumberedAsGetcodeServesThem(): void
    {
        $text = "```php\n<?php echo 1;\n```\n\n[commentquote=x]\n```js\nf();\n```\n[/commentquote]\n\n    indented\n\n`inline`";
        $html = Markdown::render($text, false, ['type' => 'g', 'pid' => 3, 'id' => 7]);
        $this->assertSame(3, preg_match_all('#/getcode\.php\?gid=7&amp;pid=3&amp;ncode=(\d)#', $html, $m));
        $this->assertSame(['1', '2', '3'], $m[1]);
        $this->assertSame([
            1 => ['lang' => 'php', 'code' => '<?php echo 1;'],
            2 => ['lang' => 'js', 'code' => 'f();'],
            3 => ['lang' => '', 'code' => 'indented'],
        ], Markdown::codes($text));
    }

    public function testPlainDropsTheMarkupAndTheQuotedComments(): void
    {
        $this->assertSame(
            'b i & <x> link',
            Markdown::plain("[commentquote=[user]a[/user]]\n[commentquote=b]\nnested\n[/commentquote]\nquoted\n[/commentquote]\n\n**b** *i* & \\<x>\n\n[link](http://e.com)")
        );
    }

    public function testTheNotificationPreviewHidesSpoilersAndQuotes(): void
    {
        $this->assertSame(
            'before after &lt;b&gt;',
            Notification::preview("before\n\n[spoiler=t]\nsecret\n[/spoiler]\n\n> quoted\n\nafter <b>")
        );
    }
}
