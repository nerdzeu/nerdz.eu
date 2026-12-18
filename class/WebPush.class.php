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

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

require_once __DIR__.'/Autoload.class.php';

/**
 * The push notifications of the browser (the service worker push-sw.php): its Web Push
 * subscription is a device of the API (platform "web"), that sends it the notifications as it
 * does to the apps. The website talks to the API with the session's token (OAuth2::streamToken),
 * so the token never reaches a URL nor a cross-origin request of the page.
 */
class WebPush
{
    private const float API_TIMEOUT = 5.0;

    // the API answers {data, message, success, ...}: data, or null on error
    private static function api(string $method, string $path, ?array $json = null): mixed
    {
        $stream = OAuth2::streamToken();
        if ($stream === null) {
            return null;
        }
        $options = [
            'headers' => ['Authorization' => 'Bearer '.$stream['token'], 'Accept' => 'application/json'],
            'timeout' => self::API_TIMEOUT,
            'http_errors' => false,
        ];
        if ($json !== null) {
            $options['json'] = $json;
        }
        try {
            $res = new Client()->request($method, rtrim(Config\API_URL, '/').'/v1'.$path, $options);
        } catch (GuzzleException) {
            return null;
        }
        $body = json_decode((string) $res->getBody(), true);

        return $res->getStatusCode() == 200 && is_array($body) && !empty($body['success']) ? ($body['data'] ?? true) : null;
    }

    // The public key (VAPID) the browser subscribes with, or null when the API has none.
    public static function publicKey(): ?string
    {
        $cache = 'webpush-vapid-key'.Config\SITE_HOST;
        $key = Utils::apcu_get($cache);
        if (!is_string($key) || $key === '') {
            $key = self::api('GET', '/me/devices/vapid');
            if (!is_string($key) || $key === '') {
                return null;
            }
            Utils::apcu_set($cache, fn () => $key, 86400);
        }

        return $key;
    }

    // Register the subscription of this browser for the logged user. The API checks it.
    public static function subscribe(string $endpoint, string $p256dh, string $auth): bool
    {
        if (!str_starts_with($endpoint, 'https://') || strlen($endpoint) > 4096 || strlen($p256dh) > 200 || strlen($auth) > 100) {
            return false;
        }
        // already registered in this session: every page asks, the API is called once
        if (isset($_SESSION['push_endpoints'][$endpoint])) {
            return true;
        }
        if (self::api('POST', '/me/devices', ['token' => $endpoint, 'platform' => 'web', 'p256dh' => $p256dh, 'auth' => $auth]) === null) {
            return false;
        }
        $_SESSION['push_endpoints'][$endpoint] = true;

        return true;
    }

    // Forget the subscription of this browser: it gets no more notifications for the user.
    public static function unsubscribe(string $endpoint): bool
    {
        unset($_SESSION['push_endpoints'][$endpoint]);
        if (!isset($_SESSION['id'])) {
            return false;
        }

        return Db::NO_ERRNO == Db::query(
            [
                'DELETE FROM "push_devices" WHERE "token" = :endpoint AND "user_id" = :me AND "platform" = \'web\'',
                [':endpoint' => $endpoint, ':me' => $_SESSION['id']],
            ],
            Db::FETCH_ERRNO
        );
    }

    // At logout: the browsers that subscribed in this session stop getting the user's notifications.
    public static function unsubscribeSession(): void
    {
        foreach (array_keys($_SESSION['push_endpoints'] ?? []) as $endpoint) {
            self::unsubscribe($endpoint);
        }
        unset($_SESSION['push_endpoints']);
    }
}
