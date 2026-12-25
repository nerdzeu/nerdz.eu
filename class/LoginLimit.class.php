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
 * The wrong passwords of the login: after some, the login answers "try later" without checking.
 * Counted for an account from an address, so that nobody locks somebody else out, and for the
 * address alone, for who tries one password on many accounts. In APCu: a restart forgets them.
 */
final class LoginLimit
{
    public const int WINDOW = 900;
    public const int MAX_ACCOUNT = 10;
    public const int MAX_ADDRESS = 100;

    /** @return array<string, int> the counters of an attempt, with their limits */
    private static function counters(string $username, string $ip): array
    {
        $prefix = Config\SITE_HOST.'login-';

        return [
            $prefix.hash('sha256', $ip.'|'.mb_strtolower($username, 'UTF-8')) => self::MAX_ACCOUNT,
            $prefix.hash('sha256', $ip) => self::MAX_ADDRESS,
        ];
    }

    public static function exceeded(string $username, string $ip): bool
    {
        return array_any(self::counters($username, $ip), fn ($max, $key) => (int) apcu_fetch($key) >= $max);
    }

    public static function failed(string $username, string $ip): void
    {
        foreach (array_keys(self::counters($username, $ip)) as $key) {
            apcu_add($key, 0, self::WINDOW);
            apcu_inc($key);
        }
    }

    /** The right password: the errors before it were typing errors. */
    public static function succeeded(string $username, string $ip): void
    {
        apcu_delete((string) array_key_first(self::counters($username, $ip)));
    }
}
