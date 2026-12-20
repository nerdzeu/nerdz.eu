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

use League\CommonMark\Node\Inline\AbstractInline;

/**
 * Inline HTML that the renderer wrote itself, from parts it escaped: a mention, a
 * hashtag, a formula. $kind says which; 'open' and 'close' are the allowed HTML tags
 * (Tags), paired into a Wrap once the document is parsed.
 */
final class Html extends AbstractInline
{
    public function __construct(public readonly string $kind, public readonly string $html, public readonly string $text = '')
    {
        parent::__construct();
    }
}
