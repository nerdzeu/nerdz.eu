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
use NERDZ\Core\Reactions;

/**
 * :name:, the image of the reaction called name (Reactions), where it is not part of a word
 * or of a time (10:30:45). The name of no reaction is text, as written.
 */
final class Reaction implements InlineParserInterface
{
    public function getMatchDefinition(): InlineParserMatch
    {
        return InlineParserMatch::regex(':(?-i:[a-z0-9_]{2,32}):(?!\w)');
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        $cursor = $inlineContext->getCursor();
        $previous = $cursor->getPosition() > 0 ? $cursor->peek(-1) : null;
        if ($previous !== null && preg_match('/^\w$/u', $previous)) {
            return false;
        }
        $text = $inlineContext->getFullMatch();
        $html = Reactions::inline(trim($text, ':'));
        if ($html === null) {
            return false;
        }
        $cursor->advanceBy($inlineContext->getFullMatchLength());
        $inlineContext->getContainer()->appendChild(new Html('reaction', $html, $text));

        return true;
    }
}
