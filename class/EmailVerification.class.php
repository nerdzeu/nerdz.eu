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
 * The links that confirm an email address (table email_verifications, migration 007 of the
 * API), /verify.php?tok=<token>&id=<id> (LinkToken), working once for VALIDITY:
 * - a sign-up (KIND_REGISTER): the account is created only when its address is confirmed;
 *   until then its username is reserved;
 * - a change of address (KIND_CHANGE): the account keeps its address until the new one is
 *   confirmed.
 */
class EmailVerification
{
    public const KIND_REGISTER = 'register';
    public const KIND_CHANGE = 'change';

    /** How long a link works, as a PostgreSQL interval. */
    public const VALIDITY = '24 hours';

    /**
     * Whether the username is taken: by an account, or by a sign-up of another address that
     * is waiting for its confirmation.
     */
    public static function usernameTaken(string $username, string $address): bool
    {
        self::deleteExpired();

        return (bool) Db::query(
            [
                'SELECT 1 FROM users WHERE lower(username) = lower(:username)
                UNION ALL
                SELECT 1 FROM email_verifications
                WHERE kind = \'register\' AND lower(data->>\'username\') = lower(:username) AND lower(email) <> lower(:address)',
                [':username' => $username, ':address' => $address],
            ],
            Db::FETCH_OBJ
        );
    }

    /**
     * The account that uses the address, if any.
     *
     * @return object|null "counter", "username" and "email" (its address as stored: the case
     *                     may differ) of the account
     */
    public static function accountOf(string $address): ?object
    {
        $account = Db::query(
            [
                'SELECT counter, username, email FROM users WHERE lower(email) = lower(:address)',
                [':address' => $address],
            ],
            Db::FETCH_OBJ
        );

        return $account ?: null;
    }

    /**
     * A sign-up waiting for the confirmation of its address. A new sign-up of the same address
     * replaces the one before (whose link no longer works).
     *
     * @param array<string, string> $userData the account, as validateuser.php leaves it (the password in clear)
     *
     * @return array{id: int, token: string}|null the link, or null when the query failed
     */
    public static function startRegistration(array $userData, string $birthDate, string $lang, string $ip, string $userAgent): ?array
    {
        self::deleteExpired();
        Db::query(
            [
                'DELETE FROM email_verifications WHERE kind = \'register\' AND lower(email) = lower(:address)',
                [':address' => $userData['email']],
            ]
        );

        $token = LinkToken::generate();
        $row = Db::query(
            [
                'INSERT INTO email_verifications(kind, token, email, data, remote_addr)
                VALUES (\'register\', :token, :address, jsonb_build_object(
                    \'username\', :username::text,
                    \'password\', crypt(:password, gen_salt(\'bf\', 7)),
                    \'name\', :name::text,
                    \'surname\', :surname::text,
                    \'birth_date\', :birth_date::text,
                    \'lang\', :lang::text,
                    \'timezone\', :timezone::text,
                    \'remote_addr\', :ip::text,
                    \'http_user_agent\', :http_user_agent::text
                ), :ip::inet)
                RETURNING id',
                [
                    ':token' => LinkToken::hash($token),
                    ':address' => $userData['email'],
                    ':username' => $userData['username'],
                    ':password' => $userData['password'],
                    ':name' => $userData['name'],
                    ':surname' => $userData['surname'],
                    ':birth_date' => $birthDate,
                    ':lang' => $lang,
                    ':timezone' => $userData['timezone'],
                    ':ip' => $ip,
                    ':http_user_agent' => $userAgent,
                ],
            ],
            Db::FETCH_OBJ
        );

        return $row ? ['id' => (int) $row->id, 'token' => $token] : null;
    }

    /**
     * Cancels the change of the address of the account $userId that waits for its confirmation:
     * with a new password, too, or who knew the old one could still take the account.
     */
    public static function cancelChange(int $userId): void
    {
        Db::query(
            [
                'DELETE FROM email_verifications WHERE kind = \'change\' AND "user" = :user',
                [':user' => $userId],
            ]
        );
    }

    /**
     * A change of the address of the account $userId, waiting for the confirmation of the new
     * one. It replaces the change asked for before (whose link no longer works).
     *
     * @return array{id: int, token: string}|null the link, or null when the query failed
     */
    public static function startChange(int $userId, string $address, string $ip): ?array
    {
        self::deleteExpired();
        self::cancelChange($userId);

        $token = LinkToken::generate();
        $row = Db::query(
            [
                'INSERT INTO email_verifications(kind, token, email, "user", remote_addr)
                VALUES (\'change\', :token, :address, :user, :ip)
                RETURNING id',
                [
                    ':token' => LinkToken::hash($token),
                    ':address' => $address,
                    ':user' => $userId,
                    ':ip' => $ip,
                ],
            ],
            Db::FETCH_OBJ
        );

        return $row ? ['id' => (int) $row->id, 'token' => $token] : null;
    }

    /**
     * A working link.
     *
     * @return object|null "id", "kind", "email" (the address to confirm) and "username" (the
     *                     account to create, or the one whose address changes), or null when
     *                     the link doesn't exist, has expired or has another token
     */
    public static function find(mixed $id, mixed $token): ?object
    {
        if (!is_numeric($id)) {
            return null;
        }

        $row = Db::query(
            [
                'SELECT v.id, v.kind, v.token, v.email, COALESCE(u.username, v.data->>\'username\') AS username
                FROM email_verifications v LEFT JOIN users u ON u.counter = v."user"
                WHERE v.id = :id AND v."time" > timezone(\'utc\', now()) - interval \''.self::VALIDITY.'\'',
                [':id' => $id],
            ],
            Db::FETCH_OBJ
        );
        if (!$row || !LinkToken::matches($token, $row->token)) {
            return null;
        }
        unset($row->token);
        $row->id = (int) $row->id;

        return $row;
    }

    /**
     * Creates the account of the sign-up $id and deletes the link, in one statement: the link
     * stays when the account can't be created.
     *
     * @return object|string the account ("counter", "username": what User::loginAccount
     *                       takes), or the key of the
     *                       language string that says why it failed (MAIL_EXISTS,
     *                       USERNAME_EXISTS: taken meanwhile, ERROR)
     */
    public static function completeRegistration(int $id): object|string
    {
        $stmt = Db::query(
            [
                'WITH v AS (
                    DELETE FROM email_verifications WHERE id = :id AND kind = \'register\' RETURNING email, data
                )
                INSERT INTO users ("username", "password", "name", "surname", "email", "birth_date", "lang", "board_lang", "timezone", "remote_addr", "http_user_agent")
                SELECT data->>\'username\', data->>\'password\', data->>\'name\', data->>\'surname\', email,
                    (data->>\'birth_date\')::date, data->>\'lang\', data->>\'lang\', data->>\'timezone\',
                    (data->>\'remote_addr\')::inet, data->>\'http_user_agent\'
                FROM v
                RETURNING counter, username',
                [':id' => $id],
            ],
            Db::FETCH_STMT
        );
        if (!$stmt instanceof \PDOStatement) {
            return self::whyNot($id);
        }
        $account = $stmt->fetch(\PDO::FETCH_OBJ);
        if (!$account) {
            return 'ERROR';
        }
        // the other sign-ups of this username can't succeed any more
        Db::query(
            [
                'DELETE FROM email_verifications WHERE kind = \'register\' AND lower(data->>\'username\') = lower(:username)',
                [':username' => $account->username],
            ]
        );

        return $account;
    }

    /**
     * Gives the account of the change $id its new address and deletes the link, in one
     * statement: the link stays when the address can't be used.
     *
     * @return object|string the account ("counter", "username", "email": its new address), or
     *                       the key of the language string that says why it failed
     *                       (MAIL_EXISTS: taken meanwhile, ERROR)
     */
    public static function completeChange(int $id): object|string
    {
        $stmt = Db::query(
            [
                'WITH v AS (
                    DELETE FROM email_verifications WHERE id = :id AND kind = \'change\' RETURNING "user", email
                )
                UPDATE users u SET email = v.email FROM v WHERE u.counter = v."user"
                RETURNING u.counter, u.username, u.email',
                [':id' => $id],
            ],
            Db::FETCH_STMT
        );
        if (!$stmt instanceof \PDOStatement) {
            return self::whyNot($id);
        }
        $account = $stmt->fetch(\PDO::FETCH_OBJ);

        return $account ?: 'ERROR';
    }

    /** Deletes the link $id: for one that could not be sent. */
    public static function delete(int $id): void
    {
        Db::query(
            [
                'DELETE FROM email_verifications WHERE id = :id',
                [':id' => $id],
            ]
        );
    }

    /** The link to send by email. */
    public static function url(int $id, string $token): string
    {
        return LinkToken::url('verify.php', $id, $token);
    }

    private static function deleteExpired(): void
    {
        Db::query(
            'DELETE FROM email_verifications WHERE "time" <= timezone(\'utc\', now()) - interval \''.self::VALIDITY.'\''
        );
    }

    /**
     * Why completing the link $id failed. A failed statement is logged by Db::query, which
     * doesn't return its message with FETCH_STMT: the unique constraints that it can break are
     * checked instead.
     */
    private static function whyNot(int $id): string
    {
        $taken = Db::query(
            [
                'SELECT
                    EXISTS (SELECT 1 FROM users u WHERE lower(u.email) = lower(v.email) AND u.counter IS DISTINCT FROM v."user") AS address,
                    EXISTS (SELECT 1 FROM users u WHERE lower(u.username) = lower(v.data->>\'username\')) AS username
                FROM email_verifications v WHERE v.id = :id',
                [':id' => $id],
            ],
            Db::FETCH_OBJ
        );
        if ($taken && $taken->address) {
            return 'MAIL_EXISTS';
        }
        if ($taken && $taken->username) {
            return 'USERNAME_EXISTS';
        }

        return 'ERROR';
    }
}
