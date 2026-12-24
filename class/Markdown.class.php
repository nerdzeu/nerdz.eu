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

namespace NERDZ\Core;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\IndentedCode;
use League\CommonMark\Extension\CommonMark\Node\Inline\Code;
use League\CommonMark\Extension\InlinesOnly\InlinesOnlyExtension;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Parser\MarkdownParser;
use NERDZ\Core\Markdown\Extension;
use NERDZ\Core\Markdown\Renderer;

require_once __DIR__.'/Autoload.class.php';

/**
 * The HTML of a message: CommonMark, GitHub's autolinks, strikethrough and tables, and
 * what nerdz adds (class/markdown/). The message is stored as the user wrote it; any HTML
 * in it is escaped, but for the few tags of Markdown\Tags.
 */
final class Markdown
{
    /** @var array<string, MarkdownConverter> */
    private static array $converters = [];

    /**
     * @param bool $truncate the compact form of the lists: thumbnails for videos and images
     * @param array{type: string, pid: int|string, id: int|string}|null $code where
     *        getcode.php finds the code blocks of the message, for their text version
     */
    public static function render(string $text, bool $truncate = false, ?array $code = null): string
    {
        Renderer::$code = $code;
        Renderer::$ncode = 0;

        return self::converter($truncate ? 'truncate' : 'full')->convert($text)->getContent();
    }

    /**
     * The code blocks of the message, in the order the page numbers them (Renderer's ncode,
     * from 1): what getcode.php serves as the text version of each.
     *
     * @return array<int, array{lang: string, code: string}>
     */
    public static function codes(string $text): array
    {
        $ret = [];
        $i = 0;
        $document = new MarkdownParser(self::converter('full')->getEnvironment())->parse($text);
        foreach ($document->iterator() as $node) {
            if ($node instanceof FencedCode || $node instanceof IndentedCode) {
                $ret[++$i] = [
                    'lang' => $node instanceof FencedCode ? (string) preg_replace('#\s.*$#s', '', trim($node->getInfo() ?? '')) : '',
                    'code' => rtrim($node->getLiteral(), "\n"),
                ];
            }
        }

        return $ret;
    }

    /** All the code of the message: its spans and its blocks, with the info line of the fenced ones. */
    public static function codeText(string $text): string
    {
        $ret = [];
        $document = new MarkdownParser(self::converter('full')->getEnvironment())->parse($text);
        foreach ($document->iterator() as $node) {
            if ($node instanceof FencedCode) {
                $ret[] = $node->getInfo() ?? '';
            }
            if ($node instanceof FencedCode || $node instanceof IndentedCode || $node instanceof Code) {
                $ret[] = $node->getLiteral();
            }
        }

        return implode("\n", $ret);
    }

    /**
     * The message as plain text on one line, without its markup and without the comments
     * it quotes: previews, notifications, the description of a page. Not HTML: escape it.
     */
    public static function plain(string $text): string
    {
        // the innermost quote first: a quote can hold quotes
        for ($i = 0; $i < 10; ++$i) {
            $text = (string) preg_replace('#^\[commentquote=[^\n]*\n(?:(?!^\[commentquote=).)*?^\[/commentquote\][ \t]*$#ms', ' ', $text, -1, $count);
            if ($count === 0) {
                break;
            }
        }
        Renderer::$code = null;
        $html = self::converter('truncate')->convert($text)->getContent();
        // the inline reactions as they are written, :name:
        $html = (string) preg_replace('#<img class="reaction-inline"[^>]* alt="([^"]*)"[^>]*>#', '$1', $html);
        $html = (string) preg_replace('#<(?:br|/p|/li|/h\d|/blockquote|/div|/tr|hr)[^>]*>#i', ' ', $html);

        return trim((string) preg_replace('#\s+#u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /** A line of inline Markdown without a paragraph: the header of a comment quote, the title of a spoiler. */
    public static function inline(string $text): string
    {
        return rtrim(self::converter('inline')->convert($text)->getContent());
    }

    private static function converter(string $mode): MarkdownConverter
    {
        if (isset(self::$converters[$mode])) {
            return self::$converters[$mode];
        }
        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            // the quotes of the quotes of the comments: chains of more than 100 exist
            'max_nesting_level' => 128,
            'renderer' => ['soft_break' => "<br />\n"],
        ]);
        $environment->addExtension($mode === 'inline' ? new InlinesOnlyExtension() : new CommonMarkCoreExtension());
        $environment->addExtension(new AutolinkExtension());
        $environment->addExtension(new StrikethroughExtension());
        if ($mode !== 'inline') {
            $environment->addExtension(new TableExtension());
        }
        $environment->addExtension(new Extension($mode === 'truncate', $mode !== 'inline'));

        return self::$converters[$mode] = new MarkdownConverter($environment);
    }
}
