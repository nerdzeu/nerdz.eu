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

/**
 * The only HTML a message can hold: <small>, <big>, <u>, and <b>, <i>, <del> where the
 * Markdown delimiters can't go (inside a word, around spaces). Without attributes. Any
 * other HTML is text: html_input is 'escape'. The tags are paired by Processor once the
 * document is parsed; a tag left without its pair is text.
 */
final class Tags implements InlineParserInterface
{
    public const array ALLOWED = ['small', 'big', 'u', 'b', 'i', 'del'];

    public function getMatchDefinition(): InlineParserMatch
    {
        return InlineParserMatch::regex('<\/?(?:'.implode('|', self::ALLOWED).')>');
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        $match = $inlineContext->getFullMatch();
        $inlineContext->getCursor()->advanceBy($inlineContext->getFullMatchLength());
        $inlineContext->getContainer()->appendChild(new Html(
            $match[1] === '/' ? 'close' : 'open',
            $match,
            strtolower(trim($match, '</>'))
        ));

        return true;
    }
}
