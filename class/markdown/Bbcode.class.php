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

namespace NERDZ\Core\Markdown;

use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;
use NERDZ\Core\Utils;

/**
 * The inline BBCode that stays: [user]name[/user] and [project]name[/project], that the
 * database reads for the mentions; [m]…[/m] and [math]…[/math], formulas that MathJax
 * renders in the browser from the text as it is; [wat].
 */
final class Bbcode implements InlineParserInterface
{
    public function getMatchDefinition(): InlineParserMatch
    {
        return InlineParserMatch::regex('\[(?:user|project)\][^\n]{1,90}?\[\/(?:user|project)\]|\[(?:m|math)\](?s:.+?)\[\/(?:m|math)\]|(?-i:\[wat\])(?!\()');
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        $match = $inlineContext->getFullMatch();
        $e = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

        if (preg_match('#^\[(user|project)\](.+)\[/(user|project)\]$#is', $match, $m)) {
            $tag = strtolower($m[1]);
            if ($tag !== strtolower($m[3])) {
                return false;
            }
            $name = trim($m[2]);
            $href = $tag === 'user' ? Utils::userLink($name) : Utils::projectLink($name);
            $node = new Html($tag, '<a href="/'.$e($href).'">'.$e($name).'</a>', $name);
        } elseif ($match === '[wat]') {
            $node = new Html('wat', '<span style="font-size:22pt">WAT</span>', 'WAT');
        } else {
            // MathJax reads the formula from the text of the page
            $node = new Html('math', $e($match), $match);
        }

        $inlineContext->getCursor()->advanceBy($inlineContext->getFullMatchLength());
        $inlineContext->getContainer()->appendChild($node);

        return true;
    }
}
