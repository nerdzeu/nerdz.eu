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

class OAuth2
{
    public const SCOPES = [
        'BASE',
        'FOLLOWERS',
        'FOLLOWING',
        'FRIENDS',
        'MESSAGES',
        'NOTIFICATIONS',
        'PMS',
        'PROFILE_COMMENTS',
        'PROFILE_MESSAGES',
        'PROFILE',
        'PROJECTS',
        'PROJECT_COMMENTS',
        'PROJECT_MESSAGES',
        'MEDIA',
    ];
    public const PERMISSIONS = ['READ', 'WRITE'];

    public static function isValidScope(string $scope): bool
    {
        $parts = explode(':', $scope);
        if (count($parts) != 2) {
            return false;
        }
        $name = strtoupper($parts[0]);
        $rw = strtoupper($parts[1]);
        return in_array($name, self::SCOPES) && in_array($rw, self::PERMISSIONS);
    }

    public static function getScopes(string $scopesString): array
    {
        $ret = [];
        $scopes = explode(' ', $scopesString);
        foreach ($scopes as $s) {
            $parts = explode(':', $s);
            if (count($parts) != 2) {
                continue;
            }
            $name = strtoupper($parts[0]);
            if (!in_array($name, self::SCOPES)) {
                continue;
            }
            $rw = array_map(strtoupper(...), explode(',', $parts[1]));
            foreach ($rw as $permission) {
                if (in_array($permission, self::PERMISSIONS)) {
                    $ret[] = "OAUTH2_{$name}_{$permission}";
                }
            }
        }

        return $ret;
    }

    // the website's own tokens, of its client (Config\STREAM_CLIENT_ID), each with one scope:
    // the stream of the notifications, and the uploads to the media host (nerdzeu/nerdz-media)
    public const STREAM_SCOPE = 'notifications:read';
    public const MEDIA_SCOPE = 'media:write';
    // how long a token of the website lasts, in seconds; it is renewed 10 minutes before
    public const STREAM_TOKEN_LIFETIME = 21600;
    private const int STREAM_TOKEN_MARGIN = 600;
    // the key in the session of the token of each scope
    private const array SESSION_KEYS = [self::STREAM_SCOPE => 'stream_token', self::MEDIA_SCOPE => 'media_token'];

    // What the database keeps of a token: its hash, so who reads the database can't use it. The
    // API (nerdz.HashToken) and the media host look for the same value.
    public static function hashToken(string $token): string
    {
        return 'sha256:'.hash('sha256', $token);
    }

    /**
     * The address of the API's stream of notifications (a websocket) for the logged user, with
     * a token that can only read the notifications (siteToken), or null when that is not
     * configured. Returns ['url' => …, 'token' => …, 'expires_in' => seconds].
     */
    public static function streamToken(): ?array
    {
        $token = self::siteToken(self::STREAM_SCOPE);
        if ($token === null) {
            return null;
        }

        // the token is not in the URL, that ends up in the logs: the page offers it as a
        // subprotocol of the websocket, new WebSocket(url, ['nerdz', 'access_token.' + token])
        return ['url' => preg_replace('#^http#i', 'ws', rtrim(Config\API_URL, '/')).'/v1/stream/me/notifications'] + $token;
    }

    /**
     * The address of the media host (api.nerdz.eu/v1/media) and a token for the logged user
     * that can only upload, list and delete their own media (siteToken), or null when that is
     * not configured. The page sends it in Authorization: Bearer. Returns ['url' => …,
     * 'token' => …, 'expires_in' => seconds].
     */
    public static function mediaToken(): ?array
    {
        $token = self::siteToken(self::MEDIA_SCOPE);
        if ($token === null) {
            return null;
        }

        return ['url' => rtrim(Config\API_URL, '/').'/v1/media'] + $token;
    }

    /**
     * An access token of the website's client for the logged user, with only $scope, or null
     * when that is not configured. The API (and the media host) check a token only by finding
     * it in oauth2_access, so the website issues it itself; it is kept in the session until
     * shortly before it expires (as the database says), or until it is gone.
     * Returns ['token' => …, 'expires_in' => seconds].
     */
    private static function siteToken(string $scope): ?array
    {
        $client = intval(Config\STREAM_CLIENT_ID);
        $key = self::SESSION_KEYS[$scope];
        if ($client <= 0 || Config\API_URL === '' || !isset($_SESSION['id'])) {
            return null;
        }

        $saved = $_SESSION[$key] ?? null;
        if (is_array($saved) && ($saved['user'] ?? 0) == $_SESSION['id']) {
            // what the API will see: the token may have gone (deleted, revoked) before the
            // session's idea of its expiry, and a dead token would be handed out until then
            $left = Db::query(
                [
                    'SELECT EXTRACT(EPOCH FROM "created_at" + "expires_in" * INTERVAL \'1 second\' - timezone(\'utc\', now())) AS "left"
                    FROM "oauth2_access" WHERE "access_token" = :token AND "client_id" = :client AND "user_id" = :me AND "scope" = :scope',
                    [':token' => self::hashToken($saved['token']), ':client' => $client, ':me' => $_SESSION['id'], ':scope' => $scope],
                ],
                Db::FETCH_OBJ
            );
            $saved['expires'] = $left ? time() + (int) $left->left : 0;
        }
        if (!is_array($saved) || ($saved['user'] ?? 0) != $_SESSION['id'] || $saved['expires'] - time() < self::STREAM_TOKEN_MARGIN) {
            $c = Db::query(['SELECT "redirect_uri" FROM "oauth2_clients" WHERE "id" = :id', [':id' => $client]], Db::FETCH_OBJ);
            if (!$c) {
                return null;
            }
            // the expired tokens of this client go away, of every user: the ones of the users who
            // don't come back would stay forever. A token is issued once a session every few hours.
            Db::query(
                [
                    'DELETE FROM "oauth2_access" WHERE "client_id" = :client
                    AND "created_at" + "expires_in" * INTERVAL \'1 second\' < timezone(\'utc\', now())',
                    [':client' => $client],
                ],
                Db::NO_RETURN
            );
            $token = bin2hex(random_bytes(32));
            if (Db::NO_ERRNO != Db::query(
                [
                    'INSERT INTO "oauth2_access" ("client_id", "access_token", "expires_in", "redirect_uri", "scope", "user_id")
                    VALUES (:client, :token, :expires, :redirect, :scope, :me)',
                    [
                        ':client' => $client,
                        ':token' => self::hashToken($token),
                        ':expires' => self::STREAM_TOKEN_LIFETIME,
                        ':redirect' => $c->redirect_uri,
                        ':scope' => $scope,
                        ':me' => $_SESSION['id'],
                    ],
                ],
                Db::FETCH_ERRNO
            )) {
                return null;
            }
            $saved = ['token' => $token, 'user' => $_SESSION['id'], 'expires' => time() + self::STREAM_TOKEN_LIFETIME];
            $_SESSION[$key] = $saved;
        }

        return ['token' => $saved['token'], 'expires_in' => $saved['expires'] - time()];
    }

    // Revoke the website's tokens of this session, of the stream and of the media (at logout).
    public static function revokeStreamToken(): void
    {
        foreach (self::SESSION_KEYS as $key) {
            if (!empty($_SESSION[$key]['token'])) {
                Db::query(
                    [
                        'DELETE FROM "oauth2_access" WHERE "access_token" = :token AND "client_id" = :client',
                        [':token' => self::hashToken($_SESSION[$key]['token']), ':client' => intval(Config\STREAM_CLIENT_ID)],
                    ],
                    Db::NO_RETURN
                );
            }
            unset($_SESSION[$key]);
        }
    }
}
