<?php

/*
Copyright (C) 2010-2020 Paolo Galeone <nessuno@nerdz.eu>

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

/**
 * The secret of a link sent by email (password reset, email verification): 128 random bits
 * in hexadecimal. Only the email has it: the database keeps hash(), so its rows don't work as
 * links.
 */
class LinkToken
{
    /** Length of a token and of its hash, in hexadecimal digits (the columns are varchar(32)). */
    public const LENGTH = 32;

    public static function generate(): string
    {
        return bin2hex(random_bytes(self::LENGTH / 2));
    }

    /** What the database keeps of a token: 128 bits of its SHA-256. */
    public static function hash(string $token): string
    {
        return substr(hash('sha256', $token), 0, self::LENGTH);
    }

    /** Whether $token, from a link, is the one of $hash, from the database. */
    public static function matches(mixed $token, string $hash): bool
    {
        return is_string($token) && strlen($token) === self::LENGTH && hash_equals($hash, self::hash($token));
    }

    /** A link of the site: $page with the token and the id of its row. */
    public static function url(string $page, int $id, string $token): string
    {
        return System::getScheme().'://'.Config\SITE_HOST.'/'.$page.'?'.http_build_query(['tok' => $token, 'id' => $id]);
    }
}
