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

use League\CommonMark\Node\Block\AbstractBlock;

/**
 * A block kept in BBCode, on lines of its own:
 *
 *   [commentquote=header]   the quote of a comment, the database reads it
 *   …markdown…
 *   [/commentquote]
 *
 *   [spoiler] or [spoiler=title]   the title is a hashtag too
 *   …markdown…
 *   [/spoiler]
 */
final class Container extends AbstractBlock
{
    public function __construct(public readonly string $tag, public readonly ?string $argument)
    {
        parent::__construct();
    }
}
