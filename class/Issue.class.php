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

require_once __DIR__.'/Autoload.class.php';

/**
 * The bugs written in the project ISSUE_BOARD: a link opens the form of a new issue on GitHub,
 * already filled in. Who wrote the post sends it, with their own GitHub account.
 */
final class Issue
{
    private const string FORM = 'https://github.com/nerdzeu/nerdz.eu/issues/new';
    private const int MAX_TITLE = 120;
    // GitHub refuses the addresses longer than about 8 KB: how long the text can be, once encoded
    private const int MAX_BODY = 6000;

    public static function url(string $message, string $post): string
    {
        $title = Markdown::plain($message);
        if (mb_strlen($title, 'UTF-8') > self::MAX_TITLE) {
            $title = mb_substr($title, 0, self::MAX_TITLE, 'UTF-8').'…';
        }

        // the post first: a text that is cut can leave a block of code open
        return self::FORM.'?title='.rawurlencode($title).'&body='.rawurlencode($post."\n\n".self::cut($message));
    }

    private static function cut(string $text): string
    {
        $short = mb_strcut($text, 0, self::MAX_BODY, 'UTF-8');
        while (($excess = strlen(rawurlencode($short)) - self::MAX_BODY) > 0) {
            // a character is at most 12 bytes, encoded
            $short = mb_substr($short, 0, -max(1, intdiv($excess, 12)), 'UTF-8');
        }

        return $short === $text ? $text : $short.'…';
    }
}
