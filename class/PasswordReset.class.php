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
 * The password-reset links (table reset_requests).
 *
 * A link is /reset.php?tok=<token>&id=<counter>. The token is 128 random bits
 * shown only in the email: the database keeps a hash of it, so its rows don't
 * work as links. A link works once, for VALIDITY after it was asked for.
 */
class PasswordReset
{
    /** How long a link works, as a PostgreSQL interval. */
    public const VALIDITY = '1 hour';

    /** At most this many working links per account: the rest are not sent. */
    public const MAX_PENDING = 3;

    /** Length of a token, in hexadecimal digits (the column is varchar(32)). */
    public const TOKEN_LENGTH = 32;

    /**
     * Creates a link for the account $userId, asked for from $ip.
     *
     * @return array{id: int, token: string}|null the link, or null when the account
     *                                            has MAX_PENDING working links already or the query failed
     */
    public static function create(int $userId, string $ip): ?array
    {
        self::deleteExpired();

        $pending = Db::query(
            [
                'SELECT COUNT(*) AS n FROM reset_requests WHERE "to" = :to',
                [':to' => $userId],
            ],
            Db::FETCH_OBJ
        );
        if (!$pending || $pending->n >= self::MAX_PENDING) {
            return null;
        }

        $token = bin2hex(random_bytes(self::TOKEN_LENGTH / 2));
        $row = Db::query(
            [
                'INSERT INTO reset_requests(remote_addr, token, "to") VALUES(:remote_addr, :token, :to) RETURNING counter',
                [
                    ':remote_addr' => $ip,
                    ':token' => self::hash($token),
                    ':to' => $userId,
                ],
            ],
            Db::FETCH_OBJ
        );
        if (!$row) {
            return null;
        }

        return ['id' => (int) $row->counter, 'token' => $token];
    }

    /**
     * The account of a working link.
     *
     * @return object|null the account ("to": its id, "username"), or null when the link
     *                     doesn't exist, has expired or has another token
     */
    public static function find(mixed $id, mixed $token): ?object
    {
        if (!is_numeric($id) || !is_string($token) || strlen($token) !== self::TOKEN_LENGTH) {
            return null;
        }

        $row = Db::query(
            [
                'SELECT r."to", r.token, u.username
                FROM reset_requests r JOIN users u ON u.counter = r."to"
                WHERE r.counter = :id
                AND r."time" > (now() at time zone \'utc\') - interval \''.self::VALIDITY.'\'',
                [':id' => $id],
            ],
            Db::FETCH_OBJ
        );
        if (!$row || !hash_equals($row->token, self::hash($token))) {
            return null;
        }

        return (object) ['to' => (int) $row->to, 'username' => $row->username];
    }

    /** Deletes every link of the account $userId: once its password changed, none works. */
    public static function deleteAll(int $userId): bool
    {
        return Db::NO_ERRNO == Db::query(
            [
                'DELETE FROM reset_requests WHERE "to" = :to',
                [':to' => $userId],
            ],
            Db::FETCH_ERRNO
        );
    }

    /** Deletes the link $id: for one that could not be sent. */
    public static function delete(int $id): void
    {
        Db::query(
            [
                'DELETE FROM reset_requests WHERE counter = :id',
                [':id' => $id],
            ]
        );
    }

    /** The link to send by email. */
    public static function url(int $id, string $token): string
    {
        return System::getScheme().'://'.Config\SITE_HOST.'/reset.php?'.http_build_query(['tok' => $token, 'id' => $id]);
    }

    private static function deleteExpired(): void
    {
        Db::query(
            'DELETE FROM reset_requests WHERE "time" <= (now() at time zone \'utc\') - interval \''.self::VALIDITY.'\''
        );
    }

    /** What the database keeps of a token: 128 bits of its SHA-256, to fit varchar(32). */
    private static function hash(string $token): string
    {
        return substr(hash('sha256', $token), 0, self::TOKEN_LENGTH);
    }
}
