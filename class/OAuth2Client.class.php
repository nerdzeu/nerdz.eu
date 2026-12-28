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

require_once __DIR__.'/Autoload.class.php';

class OAuth2Client
{
    private $id;

    public function __construct($id = null)
    {
        if ($id !== null && is_numeric($id)) {
            $this->id = $id;
        }
    }

    // A new secret for a client, and what the database keeps of it (OAuth2::hashToken): the
    // secret is shown once, when it is made.
    /** @return array{string, string} */
    public static function newSecret(): array
    {
        $secret = bin2hex(random_bytes(32));

        return [$secret, OAuth2::hashToken($secret)];
    }

    // Gives the client a new secret, in place of the one it has, and returns it; null when it can't
    // be saved.
    public function renewSecret(): ?string
    {
        [$secret, $hash] = self::newSecret();
        $errno = Db::query(
            ['UPDATE "oauth2_clients" SET "secret" = :secret WHERE "id" = :id AND "secret" <> \'\'', [':secret' => $hash, ':id' => $this->id]],
            Db::FETCH_ERRNO
        );

        return $errno == Db::NO_ERRNO ? $secret : null;
    }

    // Whether the owner of a client (a row of oauth2_clients) can delete it: not an official one, nor
    // the one the website itself uses.
    public static function isDeletable(object $client): bool
    {
        return !$client->official && (int) $client->id !== intval(Config\STREAM_CLIENT_ID);
    }

    // Whether what the owner wrote, to confirm the deletion, is the name of a client (stored escaped).
    public static function isNameOf(object $client, string $written): bool
    {
        return trim($written) === trim(html_entity_decode($client->name, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    // Deletes a client of the user, if it is deletable, and returns whether it did. Its codes, access
    // tokens and push devices go with it (ON DELETE CASCADE); its refresh tokens are deleted here.
    public function delete(int $owner): bool
    {
        $deleted = Db::query(
            [
                'WITH "tokens" AS (
                    SELECT "refresh_token_id" FROM "oauth2_access" WHERE "client_id" = :id
                ), "client" AS (
                    DELETE FROM "oauth2_clients"
                    WHERE "id" = :id AND "user_id" = :owner AND NOT "official" AND "id" <> :site
                    RETURNING "id"
                ), "refresh" AS (
                    DELETE FROM "oauth2_refresh"
                    WHERE "id" IN (SELECT "refresh_token_id" FROM "tokens") AND EXISTS (SELECT 1 FROM "client")
                )
                SELECT COUNT(*) AS "n" FROM "client"',
                [':id' => $this->id, ':owner' => $owner, ':site' => intval(Config\STREAM_CLIENT_ID)],
            ],
            Db::FETCH_OBJ
        );

        return $deleted && $deleted->n > 0;
    }

    // The applications in the public list (/applications.php), the official ones first, then by name:
    // the ones whose owners asked for it, and are not banned. official is set only in the database. name, description and username are escaped for HTML, as stored.
    /** @return list<object> */
    public static function listed(): array
    {
        return Db::query(
            'SELECT c."name", c."description", c."scope", c."official", u."username"
            FROM "oauth2_clients" c JOIN "users" u ON u."counter" = c."user_id"
            WHERE c."listed" AND NOT EXISTS (SELECT 1 FROM "ban" b WHERE b."user" = c."user_id")
            ORDER BY c."official" DESC, LOWER(c."name")',
            Db::FETCH_OBJ,
            true
        ) ?: [];
    }

    // The HTML of a description, stored escaped: with its lines, and its http(s) addresses as links.
    public static function describe(string $description): string
    {
        $html = preg_replace_callback(
            '#\bhttps?://(?:(?!&(?:quot|lt|gt|\#0?39);)[^\s<>"\'])+#iu',
            function (array $m): string {
                // the punctuation after an address is of the sentence; the one of an entity (&amp;) is not
                $url = preg_replace('/(?:(?<!&amp)[;]|[.,:!?)\]])+$/', '', $m[0]);

                return '<a href="'.$url.'" rel="nofollow noopener ugc">'.$url.'</a>'.substr($m[0], strlen((string) $url));
            },
            $description
        );

        return nl2br($html ?? $description);
    }

    public function getObject()
    {
        return Db::query(
            [
                'SELECT * FROM "oauth2_clients" WHERE "id" = :id',
                [
                    ':id' => $this->id,
                ],
            ],
            Db::FETCH_OBJ
        );
    }
}
