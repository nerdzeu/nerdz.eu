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
 * #hashtag, a link to its search: after the start of the text or a character that is not
 * part of a word, and not only digits (#1 is not a hashtag). The database's hashtag()
 * finds the same ones.
 */
final class Hashtags implements InlineParserInterface
{
    public const int MAXLEN = 44;

    public function getMatchDefinition(): InlineParserMatch
    {
        return InlineParserMatch::regex('#(?!\d+(?!\w))\w{1,'.self::MAXLEN.'}');
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        $cursor = $inlineContext->getCursor();
        $previous = $cursor->getPosition() > 0 ? $cursor->peek(-1) : null;
        if ($previous !== null && preg_match('/^\w$/u', $previous)) {
            return false;
        }
        $tag = $inlineContext->getFullMatch();
        $cursor->advanceBy($inlineContext->getFullMatchLength());
        $inlineContext->getContainer()->appendChild(new Html(
            'hashtag',
            '<a href="/search.php?q='.urlencode($tag).'">'.htmlspecialchars($tag, ENT_QUOTES, 'UTF-8').'</a>',
            $tag
        ));

        return true;
    }
}
