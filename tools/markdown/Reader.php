<?php

/*
Copyright (C) 2010-2026 Paolo Galeone <nessuno@nerdz.eu>

This program is free software: you can redistribute it and/or modify
it under the terms of the GNU Affero General Public License as published by
the Free Software Foundation, either version 3 of the License, or
(at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU Affero General Public License for more details.

You should have received a copy of the GNU Affero General Public License
along with this program.  If not, see <http://www.gnu.org/licenses/>.
*/

namespace NERDZ\Tools\Markdown;

use Dom\Element;
use Dom\Node;
use Dom\Text;
use NERDZ\Core\Config;
use NERDZ\Core\Markdown\Embeds;

/**
 * Reads the HTML of a message, of the BBCode renderer, of the Markdown one or stored by
 * old versions of the site, into the tree of BbcodeToMarkdown.
 */
final class Reader
{
    /**
     * @param list<array> $codes the code blocks taken out of the message, by placeholder number
     * @param list<array> $maths the formulas taken out of the message, by placeholder number
     */
    public function __construct(private readonly array $codes = [], private readonly array $maths = [], private readonly string $invalidUrl = '')
    {
    }

    public function children(Node $node): array
    {
        $out = [];
        foreach ($node->childNodes as $child) {
            array_push($out, ...$this->node($child));
        }

        return $out;
    }

    private function node(Node $node): array
    {
        if ($node instanceof Text) {
            return $this->text($node->data);
        }
        if (!$node instanceof Element) {
            return [];
        }
        $tag = strtolower($node->localName);
        $class = ' '.($node->getAttribute('class') ?? '').' ';
        $style = strtolower(str_replace(' ', '', $node->getAttribute('style') ?? ''));

        switch ($tag) {
            case 'br':
                return [['br']];
            case 'p':
                return [...$this->children($node), ['par']];
            case 'hr':
                return [['hr']];
            case 'strong':
            case 'b':
                if ($this->invalidUrl !== '' && trim($node->textContent) === $this->invalidUrl) {
                    return [['b', [['text', $node->textContent]]]];
                }
                return [['b', $this->children($node)]];
            case 'em':
            case 'i':
            case 'cite':
                return [['i', $this->children($node)]];
            case 'u':
            case 'ins':
                return [['u', $this->children($node)]];
            case 'del':
            case 's':
            case 'strike':
                return [['del', $this->children($node)]];
            case 'small':
                return [['small', $this->children($node)]];
            case 'big':
                return [['big', $this->children($node)]];
            case 'blockquote':
                return [['quote', $this->children($node)]];
            case 'pre':
                return [['code', true, '', $node->textContent]];
            case 'code':
                return [['code', false, '', $this->codeText($node)]];
            case 'ul':
            case 'ol':
                $items = [];
                foreach ($node->childNodes as $li) {
                    if ($li instanceof Element && strtolower($li->localName) === 'li') {
                        $items[] = $this->children($li);
                    }
                }
                return [['list', $tag === 'ol', (int) ($node->getAttribute('start') ?? 1), $items]];
            case 'li':
                return [...$this->children($node), ['br']];
            case 'a':
                return $this->anchor($node);
            case 'img':
                return $this->image($node);
            case 'iframe':
            case 'video':
            case 'audio':
            case 'embed':
                return $this->player($node);
            case 'span':
                if (str_contains($class, ' nerdz-code-wrapper ')) {
                    $code = $node->getElementsByTagName('code')->item(0);
                    return [['code', false, '', $code ? $this->codeText($code) : $node->textContent]];
                }
                return $this->styled($node, $style);
            case 'div':
                if (str_contains($class, ' qu_main ')) {
                    return $this->commentQuote($node);
                }
                if (str_contains($class, ' quote ')) {
                    return $this->quote($node);
                }
                if (str_contains($class, ' spoiler ')) {
                    return $this->spoiler($node);
                }
                if (str_contains($class, ' nerdz-code-wrapper ')) {
                    $title = $node->querySelector('.nerdz-code-title');
                    $lang = $title ? trim(preg_replace('/:.*$/s', '', $title->firstChild?->textContent ?? '')) : '';
                    $code = $node->getElementsByTagName('code')->item(0);
                    return [['code', true, $lang === 'code' ? '' : $lang, $code ? $this->codeText($code) : '']];
                }
                if (str_contains($class, ' gistload ') || str_contains(strtolower($class), ' gistload ')) {
                    return [['embed', Embeds::url('gist', (string) $node->getAttribute('data-id'))]];
                }
                if (str_contains($style, 'text-align:center') && $node->querySelector('iframe, video')) {
                    return $this->player($node->querySelector('iframe, video'));
                }
                $inner = $this->styled($node, $style);
                return [['block', $inner]];
            case 'script':
            case 'style':
                return [];
            case 'table':
            case 'h1':
            case 'h2':
            case 'h3':
            case 'h4':
            case 'h5':
            case 'h6':
                return [['block', $this->children($node)]];
            default:
                return $this->children($node);
        }
    }

    /** The text of a code element: a <br /> is a newline, a non-breaking space a space. */
    private function codeText(Node $node): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof Text) {
                $out .= $child->data;
            } elseif ($child instanceof Element && strtolower($child->localName) === 'br') {
                $out .= "\n";
            } else {
                $out .= $this->codeText($child);
            }
        }

        return str_replace("\u{A0}", ' ', $out);
    }

    /** A text, with the code blocks and the formulas that were taken out back in their place. */
    private function text(string $data): array
    {
        $out = [];
        foreach (preg_split('/([\x{E000}\x{E002}])(\d+)[\x{E001}\x{E003}]/u', $data, -1, PREG_SPLIT_DELIM_CAPTURE) as $i => $part) {
            switch ($i % 3) {
                case 0:
                    if ($part !== '') {
                        $out[] = ['text', $part];
                    }
                    break;
                case 1:
                    $kind = $part;
                    break;
                case 2:
                    $out[] = ($kind === "\u{E000}" ? $this->codes : $this->maths)[(int) $part] ?? ['text', ''];
            }
        }

        return $out;
    }

    private function styled(Element $node, string $style): array
    {
        $children = $this->children($node);
        if (str_contains($style, 'font-size:22pt') && trim($node->textContent) === 'WAT') {
            return [['wat']];
        }
        foreach (['font-weight:bold' => 'b', 'font-style:italic' => 'i', 'font-size:7pt' => 'small', 'font-size:14pt' => 'big', 'font-size:larger' => 'big', 'text-decoration:underline' => 'u', 'text-decoration:line-through' => 'del'] as $css => $kind) {
            if (str_contains($style, $css)) {
                $children = [[$kind, $children]];
            }
        }

        return $children;
    }

    private function anchor(Element $node): array
    {
        $href = trim($node->getAttribute('href') ?? '');
        $text = $node->textContent;
        $class = ' '.($node->getAttribute('class') ?? '').' ';
        if ($href === '' || str_contains($class, ' yt_frame ') || str_contains($class, ' img_frame ')) {
            return $this->children($node);
        }
        // a hashtag is text
        if (preg_match('#^/search\.php\?q=#', $href)) {
            return [['text', $text]];
        }
        if (preg_match('#^/out\.php\?url=([^&]*)#', $href, $m)) {
            $href = urldecode($m[1]);
        }
        // a mention: /name. and /project:
        if (preg_match('#^/([^/?\#]+)([.:])$#', $href, $m) && trim($text) !== '' && str_replace('+', ' ', urldecode($m[1])) === html_entity_decode(trim($text), ENT_QUOTES, 'UTF-8')) {
            return [[$m[2] === '.' ? 'user' : 'project', trim($text)]];
        }

        return [['link', $href, $this->children($node)]];
    }

    private function image(Element $node): array
    {
        if (str_contains($node->getAttribute('onload') ?? '', 'loadTweet')) {
            $id = trim($node->getAttribute('data-id') ?? '');
            if (ctype_digit($id)) {
                return [['embed', Embeds::url('twitter', $id)]];
            }
            if (($site = Embeds::identify($id)) !== null) {
                return [['embed', Embeds::url(...$site)]];
            }

            return [['link', $id, [['text', $id]]]];
        }

        $src = $node->getAttribute('src') ?? '';
        // the quotation marks around the quotes of old versions of the site
        if (preg_match('#/(?:o|c)quotes\.gif$#', $src)) {
            return [];
        }
        // a path of the site, that the browser resolved
        if (preg_match('#^/(?!/)#', $src)) {
            $src = 'https://'.Config\SITE_HOST.$src;
        }

        return [['img', self::imageUrl($src)]];
    }

    /** The image the user linked, from the proxied URL of the page. */
    public static function imageUrl(string $src): string
    {
        if (preg_match('#^https?://[^/]+/camo/[0-9a-f]+/([0-9a-f]+)$#i', $src, $m) && strlen($m[1]) % 2 === 0) {
            return hex2bin($m[1]);
        }
        if (preg_match('#^https://i0\.wp\.com/(.+)$#', $src, $m)) {
            return 'https://'.$m[1];
        }

        return $src;
    }

    /** An iframe, a video or an audio: the link it plays. */
    private function player(Element $node): array
    {
        $src = html_entity_decode(trim($node->getAttribute('src') ?? ''), ENT_QUOTES, 'UTF-8');
        $url = null;
        if (preg_match('#youtube(?:-nocookie)?\.com/(?:embed|v)/([a-z0-9_-]+)#i', $src, $m)) {
            $url = Embeds::url('youtube', $m[1]);
        } elseif (preg_match('#player\.vimeo\.com/video/(\d+)#i', $src, $m)) {
            $url = Embeds::url('vimeo', $m[1]);
        } elseif (preg_match('#dailymotion\.com/embed/video/([a-z0-9]+)#i', $src, $m)) {
            $url = Embeds::url('dailymotion', $m[1]);
        } elseif (preg_match('#facebook\.com/video/embed\?video_id=(\d+)#i', $src, $m)) {
            $url = Embeds::url('facebook', $m[1]);
        } elseif (preg_match('#i\.imgur\.com/([a-z0-9_-]+)\.webm#i', $src, $m)) {
            $url = Embeds::url('imgur', $m[1]);
        } elseif (preg_match('#embed\.spotify\.com/\?uri=spotify:(?:user:[^:]+:)?(track|playlist|album):([a-z0-9]+)#i', $src, $m)) {
            $url = Embeds::url('spotify', strtolower($m[1]).'/'.$m[2]);
        } elseif (preg_match('#open\.spotify\.com/embed/(\w+/\w+)#i', $src, $m)) {
            $url = Embeds::url('spotify', $m[1]);
        } elseif (preg_match('#w\.soundcloud\.com/player/\?url=([^&]+)#i', $src, $m)) {
            $url = rawurldecode($m[1]);
        } elseif (preg_match('#deezer\.com/plugins/player\?.*type=(tracks|album|playlist).*&id=(\d+)#i', $src, $m)) {
            $url = Embeds::url('deezer', ($m[1] === 'tracks' ? 'track' : $m[1]).'/'.$m[2]);
        }
        if ($url !== null && ($site = Embeds::identify($url)) !== null) {
            return [['embed', Embeds::url(...$site)]];
        }
        if ($src === '') {
            return [];
        }

        // a player of another site: its link
        return [['link', $src, [['text', $src]]]];
    }

    /** <div class="qu_main"><div class="qu_user">header</div>…</div> */
    private function commentQuote(Element $node): array
    {
        $header = [];
        $body = [];
        foreach ($node->childNodes as $child) {
            if ($header === [] && $child instanceof Element && str_contains(' '.$child->getAttribute('class').' ', ' qu_user ')) {
                $header = $this->children($child);
                continue;
            }
            array_push($body, ...$this->node($child));
        }

        return [['cquote', $header, $body]];
    }

    /** <div class="quote">[<div>name:</div>] … <blockquote>text</blockquote> …</div> */
    private function quote(Element $node): array
    {
        $body = [];
        foreach ($node->childNodes as $child) {
            if (!$child instanceof Element) {
                continue;
            }
            $style = strtolower(str_replace(' ', '', $child->getAttribute('style') ?? ''));
            if (strtolower($child->localName) === 'div' && str_contains($style, 'font-weight:bold')) {
                $body[] = ['author', $this->children($child)];
            } elseif ($blockquote = ($child->localName === 'blockquote' ? $child : $child->querySelector('blockquote'))) {
                array_push($body, ...$this->children($blockquote));
            }
        }

        return [['quote', $body]];
    }

    /** <div class="spoiler"><span>title:</span><div><hr /></div><div>text</div></div> */
    private function spoiler(Element $node): array
    {
        $title = null;
        $body = [];
        $divs = [];
        foreach ($node->childNodes as $child) {
            if (!$child instanceof Element) {
                continue;
            }
            if ($title === null && strtolower($child->localName) === 'span') {
                $title = $this->children($child);
                // the trailing colon is the renderer's
                $last = count($title) - 1;
                if ($last >= 0 && $title[$last][0] === 'text') {
                    $title[$last][1] = preg_replace('/:\s*$/', '', $title[$last][1]);
                }
                if (count($title) === 1 && $title[0][0] === 'text' && trim($title[0][1]) === 'SPOILER') {
                    $title = false;
                }
            } elseif (strtolower($child->localName) === 'div') {
                $divs[] = $child;
            }
        }
        if ($divs !== []) {
            $body = $this->children(end($divs));
        }

        return [['spoiler', $title === false ? null : $title, $body]];
    }
}
