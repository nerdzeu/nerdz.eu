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

use League\CommonMark\Parser\Block\BlockStart;
use League\CommonMark\Parser\Block\BlockStartParserInterface;
use League\CommonMark\Parser\Cursor;
use League\CommonMark\Parser\MarkdownParserStateInterface;

/**
 * The blocks that start on a line of their own: [commentquote=…], [spoiler] and
 * [spoiler=…] (Container), and a link alone on its line to a site of Embeds (Embed). Both
 * can interrupt a paragraph, as a block quote can: the line before needs no blank line.
 */
final class Blocks implements BlockStartParserInterface
{
    public function tryStart(Cursor $cursor, MarkdownParserStateInterface $parserState): ?BlockStart
    {
        if ($cursor->isIndented()) {
            return BlockStart::none();
        }
        $cursor->advanceToNextNonSpaceOrTab();
        $line = $cursor->getRemainder();

        if (preg_match('#^\[(commentquote)=(.+)\][ \t]*$#i', $line, $m) || preg_match('#^\[(spoiler)(?:=(.+))?\][ \t]*$#i', $line, $m)) {
            $cursor->advanceToEnd();

            return BlockStart::of(new ContainerParser(new Container(strtolower($m[1]), isset($m[2]) ? trim($m[2]) : null)))->at($cursor);
        }

        if (preg_match('#^(https?://\S+)[ \t]*$#i', $line, $m) && Embeds::identify($m[1]) !== null) {
            $cursor->advanceToEnd();

            return BlockStart::of(new EmbedParser(new Embed($m[1])))->at($cursor);
        }

        return BlockStart::none();
    }
}
