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
use Dom\HTMLDocument;
use Dom\Node;
use NERDZ\Core\Config;
use NERDZ\Core\Markdown;
use NERDZ\Core\Markdown\Embeds;

/**
 * The migration of a stored message from BBCode to Markdown.
 *
 * The message is not parsed again: it goes through the BBCode renderer the site uses
 * before Markdown (Legacy::bbcode), and the Markdown is written from the HTML that renderer gives,
 * so what the site shows is what is converted, quirks included (an unclosed tag stays
 * text, the eleventh video of a message is not embedded, the HTML that old versions of
 * the site stored is converted too). Code blocks and formulas are taken out before, as
 * bbcode() does, to keep their text exactly.
 *
 * Both renderings go through the same reading of the HTML (tree()) into a small tree:
 *
 *   ['text', string]  ['br']  ['par']  ['hr']  ['wat']  ['math', raw]
 *   ['b'|'i'|'u'|'del'|'small'|'big', children]
 *   ['link', href, children]  ['user', name]  ['project', name]  ['img', src]
 *   ['embed', url]  ['code', block?, lang, text]
 *   ['quote', children]  ['cquote', header, children]  ['spoiler', ?title, children]
 *   ['list', ordered?, start, [children, …]]
 *
 * and convert() checks the Markdown it writes: rendered by Markdown::render, the tree
 * must be the same, as canonical() writes it. If it is not, the Markdown is written
 * again with every punctuation character escaped; if it still is not, the difference is
 * reported, for a person to look at.
 */
final class BbcodeToMarkdown
{
    private const string CODE_OPEN = "\u{E000}";
    private const string CODE_CLOSE = "\u{E001}";
    private const string MATH_OPEN = "\u{E002}";
    private const string MATH_CLOSE = "\u{E003}";

    private readonly Legacy $messages;
    private readonly string $invalidUrl;

    /** escape every ASCII punctuation character of the text, not only the ones that need it */
    private bool $full = false;

    /**
     * *, _, ~ and ` of the text stay as they are: whoever wrote them meant Markdown. The
     * message is accepted if it renders as before but for its formatting (status 'markdown').
     */
    private bool $liberal = true;

    /** the text is the text of a link: no bracket can stay unescaped */
    private bool $inLink = false;

    public function __construct()
    {
        $this->messages = new Legacy();
        $this->invalidUrl = new \NERDZ\Core\User()->lang('INVALID_URL');
    }

    /**
     * @return array{markdown: string, status: 'same'|'markdown'|'escaped'|'different', old: string, new: string}
     */
    public function convert(string $stored): array
    {
        $tree = $this->oldTree($stored);
        $old = self::canonical($tree);

        // 1. the *, _, ~ and ` of the text as Markdown
        $this->liberal = true;
        $markdown = $this->markdown($tree);
        $newTree = self::tree(Markdown::render($markdown));
        $new = self::canonical($newTree);
        if ($new === $old) {
            return ['markdown' => $markdown, 'status' => 'same', 'old' => $old, 'new' => $new];
        }
        if (self::canonical($newTree, true) === self::canonical($tree, true)) {
            return ['markdown' => $markdown, 'status' => 'markdown', 'old' => $old, 'new' => $new];
        }

        // 2. escaped: they render as before
        $this->liberal = false;
        $strict = $this->markdown($tree);
        $this->liberal = true;
        $newStrict = self::canonical(self::tree(Markdown::render($strict)));
        if ($newStrict === $old) {
            return ['markdown' => $strict, 'status' => 'same', 'old' => $old, 'new' => $newStrict];
        }

        // 3. every punctuation character escaped
        $this->full = true;
        $escaped = $this->markdown($tree);
        $this->full = false;
        $newEscaped = self::canonical(self::tree(Markdown::render($escaped)));
        if ($newEscaped === $old) {
            return ['markdown' => $escaped, 'status' => 'escaped', 'old' => $old, 'new' => $newEscaped];
        }

        return ['markdown' => $strict, 'status' => 'different', 'old' => $old, 'new' => $newStrict];
    }

    /** The tree of what the BBCode renderer shows of a stored message. */
    public function oldTree(string $stored): array
    {
        $stored = self::repairUrls($stored);
        // code blocks first, as bbcode() does: their text is never parsed
        $codes = [];
        foreach ($this->messages->getCodes($stored) as $code) {
            $placeholder = self::CODE_OPEN.count($codes).self::CODE_CLOSE;
            $stored = str_ireplace("[{$code['tag']}={$code['lang']}]{$code['code']}[/{$code['tag']}]", $placeholder, $stored, $n);
            if ($n > 0) {
                $codes[] = ['code', $code['tag'] === 'code', self::decode($code['lang']), str_replace("\r\n", "\n", self::decode($code['code']))];
            }
        }
        // then the formulas, as bbcode() does
        $maths = [];
        $stored = preg_replace_callback('#(\[math\]|\[m\])(.+?)(\[/math\]|\[/m\])#is', function ($m) use (&$maths) {
            $maths[] = ['math', $m[1].self::decode(strip_tags($m[2])).$m[3]];

            return self::MATH_OPEN.(count($maths) - 1).self::MATH_CLOSE;
        }, $stored);

        return self::tree($this->messages->bbcode($stored), $codes, $maths, $this->invalidUrl);
    }

    /**
     * A [url] the BBCode renderer refused for a space in it showed an error in place of the
     * link: the link it meant, with the space encoded.
     */
    private static function repairUrls(string $stored): string
    {
        $repair = static function (string $url): string {
            $trimmed = trim($url);
            if (!str_contains($trimmed, ' ') || \NERDZ\Core\Utils::isValidURL($trimmed) || \NERDZ\Core\Utils::isValidURL('http://'.$trimmed)) {
                return $url;
            }
            $encoded = str_replace(' ', '%20', $trimmed);

            return \NERDZ\Core\Utils::isValidURL($encoded) || \NERDZ\Core\Utils::isValidURL('http://'.$encoded) ? $encoded : $url;
        };
        $stored = preg_replace_callback('#\[url=(&quot;)?(.+?)(&quot;)?\]#i', static fn ($m) => '[url='.$m[1].$repair($m[2]).($m[3] ?? '').']', $stored);

        return preg_replace_callback('#\[url\]([^\[]+?)\[/url\]#i', static fn ($m) => '[url]'.$repair($m[1]).'[/url]', $stored);
    }

    private static function decode(string $s): string
    {
        return html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    // ------------------------------------------------------------------------------------
    // HTML → tree

    /** The tree of the HTML of either renderer. */
    public static function tree(string $html, array $codes = [], array $maths = [], string $invalidUrl = ''): array
    {
        $doc = HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR, 'UTF-8');

        return new Reader($codes, $maths, $invalidUrl)->children($doc->body);
    }

    // ------------------------------------------------------------------------------------
    // tree → canonical text, to compare two renderings

    /** $loose: without bold, italic, strikethrough, inline code and the characters that make them */
    public static function canonical(array $tree, bool $loose = false): string
    {
        self::$loose = $loose;
        $s = self::canon($tree);
        self::$loose = false;
        if ($loose) {
            $s = str_replace(['*', '_', '~', '`'], '', $s);
        }
        // a line break, a paragraph: the same; around a block, nothing
        foreach (['/[ \t]*¶[ \t¶]*/u' => '¶', '/[ ¶]*\n[ ¶\n]*/u' => "\n", '/([\(\{|])[ ¶\n]+|[ ¶\n]+([\)\}|])/u' => '$1$2', '/\s*([()])\s*/u' => '$1', '/[ \x{A0}]{2,}/u' => ' ', '/[ ¶]*\n[ ¶\n]*/u' => '¶'] as $regex => $replacement) {
            $s = preg_replace($regex, $replacement, $s);
            if ($s === null) {
                throw new \RuntimeException('canonical: '.preg_last_error_msg());
            }
        }

        return trim($s, " ¶\n");
    }

    private static bool $loose = false;

    private static function canon(array $nodes): string
    {
        $out = '';
        foreach ($nodes as $node) {
            $out .= match ($node[0]) {
                'text' => preg_replace('/\s+/u', ' ', $node[1]),
                'br', 'par' => '¶',
                'hr' => "\nHR\n",
                'wat' => 'WAT',
                'math' => preg_replace('/\s+/u', ' ', $node[1]),
                'b', 'i', 'del' => self::$loose ? self::canon($node[1]) : self::canonWrap($node),
                'u', 'small', 'big' => self::canonWrap($node),
                'author' => (self::$loose ? self::canon($node[1]) : self::canonWrap(['b', $node[1]])).'¶',
                'link' => self::canonLink($node),
                'user' => '@'.$node[1],
                'project' => '@@'.$node[1],
                'img' => 'IMG<'.self::canonUrl($node[1]).'>',
                'embed' => "\nEMBED<".implode(':', Embeds::identify($node[1]) ?? ['?', $node[1]]).">\n",
                'code' => self::$loose && !$node[1] ? preg_replace('/\s+/u', ' ', $node[3]) : ($node[1] ? "\nCODE" : 'CODE').'{'.trim(preg_replace('/\s+/u', ' ', $node[3])).'}'.($node[1] ? "\n" : ''),
                'quote' => "\nQUOTE{".self::canon($node[1])."}\n",
                'cquote' => "\nCQUOTE[".self::canon($node[1]).']{'.self::canon($node[2])."}\n",
                'spoiler' => "\nSPOILER[".($node[1] === null ? '' : self::canon($node[1])).']{'.self::canon($node[2])."}\n",
                'list' => "\nLIST".($node[1] ? '1' : '').'{'.implode('|', array_map(self::canon(...), $node[3]))."}\n",
                'block' => "\n".self::canon($node[1])."\n",
                default => '?'.$node[0].'?',
            };
        }

        return $out;
    }

    /** Nested formatting is a set: <b><i>x</i></b> is <i><b>x</b></i>. */
    private static function canonWrap(array $node): string
    {
        $kinds = [];
        while (in_array($node[0], ['b', 'i', 'u', 'del', 'small', 'big'], true)) {
            $kinds[] = $node[0];
            $content = array_values(array_filter($node[1], static fn ($n) => !($n[0] === 'text' && trim($n[1]) === '')));
            if (count($content) !== 1 || !in_array($content[0][0], ['b', 'i', 'u', 'del', 'small', 'big'], true)) {
                break;
            }
            $node = $content[0];
        }
        $inner = self::canon($node[1]);
        if (trim($inner, " ¶\n") === '') {
            return $inner;
        }
        $kinds = array_unique($kinds);
        sort($kinds);
        $open = implode('', array_map(static fn ($k) => strtoupper($k).'(', $kinds));
        $close = str_repeat(')', count($kinds));

        // formatting over some lines is the formatting of each line
        return implode('¶', array_map(
            static fn ($line) => trim($line) === '' ? $line : $open.$line.$close,
            explode('¶', $inner)
        ));
    }

    private static function canonUrl(string $url): string
    {
        $decoded = rawurldecode(trim($url));

        return preg_replace('#^https?://#i', '//', mb_check_encoding($decoded, 'UTF-8') ? $decoded : trim($url));
    }

    /** A link whose text is its URL is the URL: the old renderer did not link the URLs of the text, GFM does. */
    private static function canonLink(array $node): string
    {
        $text = trim(preg_replace('/\s*¶[\s¶]*/u', ' ', self::canon($node[2])));
        $url = self::canonUrl($node[1]);
        if (self::canonUrl($text) === $url || self::canonUrl('http://'.$text) === $url || 'mailto:'.$text === $url) {
            return $text;
        }

        return 'A<'.$url.'>('.$text.')';
    }

    // ------------------------------------------------------------------------------------
    // tree → Markdown

    public function markdown(array $tree): string
    {
        return trim($this->blocks($tree), "\n");
    }

    /** Some nodes in a row: inline ones and blocks. */
    private function blocks(array $nodes): string
    {
        $out = '';
        foreach ($nodes as $node) {
            switch ($node[0]) {
                case 'par':
                    self::newlines($out, 2);
                    break;
                case 'br':
                    // after a block: a blank line is enough
                    if (!str_ends_with($out, "\n\n")) {
                        $out .= "\n";
                    }
                    break;
                case 'author':
                    $out .= '**'.trim($this->inline($node[1], true)).'**'."\n";
                    break;
                case 'hr':
                    // *** and not ---: after a line of text, --- makes it a heading
                    self::newlines($out, 2);
                    $out .= "***\n\n";
                    break;
                case 'embed':
                    self::newlines($out, 1);
                    $out .= $node[1]."\n";
                    break;
                case 'code':
                    if ($node[1] || str_contains($node[3], "\n")) {
                        self::newlines($out, 1);
                        $out .= self::fence($node[2], $node[3]);
                    } else {
                        $out .= self::codeSpan($node[3]);
                    }
                    break;
                case 'quote':
                    self::newlines($out, 2);
                    $inner = trim($this->blocks($node[1]), "\n");
                    $out .= preg_replace('/^/m', '> ', $inner)."\n\n";
                    $out = preg_replace('/^> $/m', '>', $out);
                    break;
                case 'cquote':
                case 'spoiler':
                    self::newlines($out, 1);
                    $tag = $node[0] === 'cquote' ? 'commentquote' : 'spoiler';
                    $head = $node[1] === null ? '' : '='.trim(str_replace("\n", ' ', $this->inline($node[1], false)));
                    if ($tag === 'commentquote' && $head === '=') {
                        $head = '= ';
                    }
                    $inner = trim($this->blocks($node[2]), "\n");
                    $out .= "[{$tag}{$head}]\n".($inner === '' ? '' : $inner."\n")."[/{$tag}]\n";
                    break;
                case 'list':
                    self::newlines($out, 2);
                    foreach ($node[3] as $i => $item) {
                        $marker = $node[1] ? ($node[2] + $i).'. ' : '- ';
                        $inner = trim($this->blocks($item), "\n");
                        $pad = str_repeat(' ', strlen($marker));
                        $out .= $marker.preg_replace('/\n(?!\n)/', "\n".$pad, $inner)."\n";
                    }
                    $out .= "\n";
                    break;
                case 'block':
                    self::newlines($out, 1);
                    $out .= $this->blocks($node[1]);
                    self::newlines($out, 1);
                    break;
                default:
                    $out .= $this->inline([$node], self::atLineStart($out));
            }
        }

        return $out;
    }

    private static function atLineStart(string $out): bool
    {
        return $out === '' || str_ends_with($out, "\n");
    }

    private static function newlines(string &$out, int $n): void
    {
        if ($out === '') {
            return;
        }
        $have = strlen($out) - strlen(rtrim($out, "\n"));
        if ($have < $n) {
            $out .= str_repeat("\n", $n - $have);
        }
    }

    /** Inline nodes. $lineStart: the first is at the start of a line. */
    private function inline(array $nodes, bool $lineStart): string
    {
        $out = '';
        foreach ($nodes as $node) {
            $start = $lineStart && $out === '' || str_ends_with($out, "\n");
            switch ($node[0]) {
                case 'text':
                    $out .= $this->escape(preg_replace('/[\r\n\t]+/', ' ', $node[1]), $start);
                    break;
                case 'br':
                    $out .= "\n";
                    break;
                case 'wat':
                    $out .= '[wat]';
                    break;
                case 'math':
                    // TeX: a newline is a space, but after a comment. On one line, no line of
                    // the formula can start a Markdown block, nor a blank one end its paragraph.
                    $out .= preg_match('/(?<!\\\\)%/', $node[1])
                        ? preg_replace('/\n\s*\n/', "\n", $node[1])
                        : preg_replace('/\s*\n\s*/', ' ', $node[1]);
                    break;
                case 'user':
                    $out .= '[user]'.$node[1].'[/user]';
                    break;
                case 'project':
                    $out .= '[project]'.$node[1].'[/project]';
                    break;
                case 'img':
                    $out .= '!['.']('.self::destination($node[1]).')';
                    break;
                case 'link':
                    $out .= $this->link($node[1], $node[2], $start);
                    break;
                case 'b':
                case 'i':
                case 'del':
                case 'u':
                case 'small':
                case 'big':
                    $out .= $this->wrap($node[0], $node[1], $start);
                    break;
                default:
                    // a block inside inline content (a quote inside a link…): as a block
                    $out .= $this->blocks([$node]);
            }
        }

        return $out;
    }

    private const array BLOCKS = ['par', 'hr', 'embed', 'quote', 'cquote', 'spoiler', 'list', 'block'];

    private static function hasBlocks(array $nodes): bool
    {
        foreach ($nodes as $node) {
            if (in_array($node[0], self::BLOCKS, true) || ($node[0] === 'code' && ($node[1] || str_contains($node[3], "\n")))) {
                return true;
            }
            if (in_array($node[0], ['b', 'i', 'u', 'del', 'small', 'big'], true) && self::hasBlocks($node[1])) {
                return true;
            }
            if ($node[0] === 'link' && self::hasBlocks($node[2])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Formatting: Markdown's delimiters where they work for sure, around a text that
     * starts and ends with a letter or a digit; the HTML tag otherwise. A block inside
     * loses the formatting: Markdown has no bold block.
     */
    private function wrap(string $kind, array $children, bool $lineStart): string
    {
        if (self::hasBlocks($children)) {
            return $this->blocks($children);
        }
        $inner = $this->inline($children, $lineStart);
        if (trim($inner) === '') {
            return $inner;
        }
        // the spaces around go outside
        preg_match('/^(\s*)(.*?)(\s*)$/su', $inner, $m);
        [$before, $inner, $after] = [$m[1], $m[2], $m[3]];
        $paragraphs = preg_split('/\n{2,}/', $inner);
        $delimiter = ['b' => '**', 'i' => '*', 'del' => '~~'][$kind] ?? null;
        $wrapped = [];
        foreach ($paragraphs as $text) {
            if ($delimiter !== null && preg_match('/^[\p{L}\p{N}].*[\p{L}\p{N}]$|^[\p{L}\p{N}]$/su', $text) && !str_contains($text, $delimiter[0])) {
                $wrapped[] = $delimiter.$text.$delimiter;
            } else {
                $wrapped[] = "<{$kind}>{$text}</{$kind}>";
            }
        }

        return $before.implode("\n\n", $wrapped).$after;
    }

    private function link(string $href, array $children, bool $lineStart): string
    {
        $text = '';
        foreach ($children as $child) {
            $text .= $child[0] === 'text' ? $child[1] : "\0";
        }
        $href = trim($href);
        if ($text === $href && preg_match('#^https?://[^\s<>]+$#i', $href)) {
            return '<'.$href.'>';
        }
        if (self::hasBlocks($children)) {
            return $this->blocks($children).' <'.self::destination($href, true).'>';
        }
        $this->inLink = true;
        $label = $this->inline($children, false);
        $this->inLink = false;

        // a link is on one line: a line of its text could start a block
        return '['.preg_replace('/\s*\n\s*/', ' ', $label).']('.self::destination($href).')';
    }

    private static function destination(string $url, bool $bare = false): string
    {
        $url = preg_replace('/&(?=#?[a-zA-Z0-9]+;)/', '%26', str_replace([' ', '<', '>'], ['%20', '%3C', '%3E'], trim($url)));
        if ($bare) {
            return $url;
        }
        if (preg_match('/^[^()\\\\]*$/', $url) || self::balanced($url)) {
            return str_replace('\\', '%5C', $url);
        }

        return '<'.str_replace('\\', '%5C', $url).'>';
    }

    private static function balanced(string $url): bool
    {
        $depth = 0;
        foreach (str_split($url) as $c) {
            $depth += $c === '(' ? 1 : ($c === ')' ? -1 : 0);
            if ($depth < 0) {
                return false;
            }
        }

        return $depth === 0 && !str_contains($url, '\\');
    }

    private static function codeSpan(string $code): string
    {
        preg_match_all('/`+/', $code, $m);
        $n = max(array_map(strlen(...), $m[0] ?: [''])) + 1;
        $fence = str_repeat('`', $n);
        $pad = (str_starts_with($code, '`') || str_ends_with($code, '`') || (str_starts_with($code, ' ') && str_ends_with($code, ' ') && trim($code) !== '')) ? ' ' : '';

        return $fence.$pad.$code.$pad.$fence;
    }

    private static function fence(string $lang, string $code): string
    {
        $code = rtrim($code, "\n");
        $char = str_contains($lang, '`') ? '~' : '`';
        preg_match_all('/^[ \t]*('.preg_quote($char, '/').'{3,})/m', $code, $m);
        $n = max(3, ...array_map(static fn ($f) => strlen($f) + 1, $m[1] ?: ['']));
        $fence = str_repeat($char, $n);

        return $fence.str_replace("\n", ' ', $lang)."\n".$code."\n".$fence."\n";
    }

    /**
     * The text, with a backslash before what Markdown would read as markup. $lineStart: the
     * text starts a line, where #, >, -, + and 1. start blocks.
     */
    private function escape(string $text, bool $lineStart): string
    {
        if ($lineStart) {
            $text = ltrim($text, " \t");
        }
        if ($text === '') {
            return '';
        }

        if ($this->full) {
            // every ASCII punctuation character but # (hashtags) and @
            $text = preg_replace('/[!-"$-\/:-?\[-`{-~]/', '\\\\$0', $text);
            if ($lineStart) {
                $text = preg_replace('/^#(?=\s|$)/', '\\\\#', $text);
            }

            return $text;
        }

        // what GFM links by itself, URLs and addresses, stays as it is: an escape would be part of the link
        if (!$this->inLink && preg_match('/(?:https?:\/\/|www\.)[^\s<>`\[\]]+|[\w.+-]+@[\w-]+(?:\.[\w-]+)+/i', $text)) {
            $parts = preg_split('/((?:https?:\/\/|www\.)[^\s<>`\[\]]+|[\w.+-]+@[\w-]+(?:\.[\w-]+)+)/i', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
            $out = '';
            foreach ($parts as $i => $part) {
                $out .= $i % 2 === 1 ? $part : $this->escape($part, $lineStart && $i === 0);
            }

            return $lineStart && preg_match('#^https?://\S+\s*$#i', $text) ? '<'.rtrim($text).'>' : $out;
        }
        $text = preg_replace('/\\\\(?=[!-\/:-@\[-`{-~]|$)/', '\\\\\\\\', $text);
        // what was clearly written as Markdown stays: emphasis around words (*vero*, _molto_,
        // **tutte**, ~~no~~) and code on a line (`rm -rf /`). Not *_*, *w*, a*b*c, /dev/*.
        $kept = [];
        if ($this->liberal) {
            $keep = static function (string $s) use (&$kept): string {
                $kept[] = $s;

                return "\u{E010}".(count($kept) - 1)."\u{E011}";
            };
            $text = preg_replace_callback('/(?<![\p{L}\p{N}`])`[^`\n]*[^`\s][^`\n]*`(?![\p{L}\p{N}`])/u', static fn ($m) => $keep($m[0]), $text);
            // *x* in the middle of a sentence ("nel *vero* senso"); alone or at its end it is
            // an action ("*pat pat*", "No *trollface*") and stays as it is
            $text = preg_replace_callback(
                '/(?<![\p{L}\p{N}*_~\\\\])(\*\*|__|\*|_|~~)(\p{L}[^*_~`\n]*?\p{L})\1(?![\p{L}\p{N}@*_~])/u',
                static function ($m) use ($keep, $text): string {
                    [$match, $at] = $m[0];
                    if ($m[1][0] === '*'
                        && !(preg_match('/[\p{L}\p{N},;:]\s+$/u', substr($text, 0, $at)) && preg_match('/^\s+[\p{L}\p{N}]/u', substr($text, $at + strlen($match))))
                    ) {
                        return $match;
                    }

                    return $keep($m[1][0]).$m[2][0].$keep($m[1][0]);
                },
                $text,
                flags: PREG_OFFSET_CAPTURE
            );
        }
        $text = preg_replace('/[`*]/', '\\\\$0', $text);
        $text = preg_replace('/(?<![\p{L}\p{N}])_|_(?![\p{L}\p{N}])/u', '\\\\_', $text);
        $text = str_replace('~', '\\~', $text);
        $text = preg_replace('/\[(?=\/?(?:user|project|m|math|wat|commentquote|spoiler)\b)/i', '\\\\[', $text);
        $text = $this->inLink ? preg_replace('/[\[\]]/', '\\\\$0', $text) : preg_replace('/\](?=[(\[:])/', '\\\\]', $text);
        $text = preg_replace('/<(?=[a-zA-Z0-9\/!?]|$)/', '\\\\<', $text);
        $text = preg_replace('/&(?=#?[a-zA-Z0-9]+;)/', '\\\\&', $text);
        // a URL alone on its line: an embed
        if ($lineStart && preg_match('#^https?://\S+\s*$#i', $text)) {
            $text = '<'.rtrim($text).'>';
        }

        if ($lineStart) {
            $text = preg_replace(
                ['/^(#{1,6})(?=\s|$)/', '/^>/', '/^([-+])(?=\s|$)/', '/^(\d{1,9})([.)])(?=\s|$)/', '/^([=-])(?=[=\-\s]*$)/', '/^\|/'],
                ['\\\\$1', '\\\\>', '\\\\$1', '$1\\\\$2', '\\\\$1', '\\\\|'],
                $text
            );
        }

        return preg_replace_callback('/\x{E010}(\d+)\x{E011}/u', static fn ($m) => $kept[(int) $m[1]], $text);
    }
}
