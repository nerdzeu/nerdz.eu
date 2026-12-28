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
require_once __DIR__.'/vendor/autoload.php';
use Uri\WhatWg\Url;
use voku\helper\HtmlMin;

class Utils
{
    public static $REGISTER_DB_MESSAGE = ['error', 'REGISTER'];
    public static $ERROR_DB_MESSAGE = ['error', 'ERROR'];

    public static function apcu_getLastModified($key)
    {
        $info = apcu_key_info($key);

        return $info['mtime'] ?? $info['creation_time'] ?? 0;
    }

    public static function apcu_get($key)
    {
        if (apcu_exists($key)) {
            return unserialize(apcu_fetch($key));
        }

        return;
    }

    public static function apcu_set($key, callable $setter, $ttl)
    {
        $ret = $setter();
        apcu_store($key, serialize($ret), $ttl);
        return $ret;
    }

    /**
     * $text without the spaces and the control characters around it, the invisible ones of
     * Latin-1 too (U+0081…U+00AD). They are characters, not bytes: trim() with "\xA0" cuts in
     * half a final "à", that is C3 A0 in UTF-8.
     */
    public static function trimText(string $text): string
    {
        return mb_trim($text, "\x00\t\n\r\x0B \x7F\u{81}\u{8D}\u{8F}\u{90}\u{9D}\u{A0}\u{AD}", 'UTF-8');
    }

    public static function isValidURL($url)
    {
        // FILTER_VALIDATE_URL is not protocol agnostic
        if (str_starts_with($url, '//')) {
            $value = 'http:'.$url;
        } else {
            $value = $url;
        }

        // the scheme is case insensitive: phones write Https://
        return preg_match('#^https?://#i', $value) === 1 &&
            filter_var($value, FILTER_VALIDATE_URL) !== false;
    }

    /**
     * $url with its host in ASCII, as browsers ask for it: https://città.it is https://xn--citt-3na.it.
     * Any other address stays as it is.
     */
    public static function asciiHost(string $url): string
    {
        if (!preg_match('#^((?:https?:)?//)([^/?\#]*(?:%|[^\x00-\x7f])[^/?\#]*)(.*)$#is', $url, $m)) {
            return $url;
        }
        $host = Url::parse('https://'.$m[2])?->getAsciiHost();

        // with a user or a port it is left out: nobody writes them in a link with accents
        return $host === null || preg_match('/[@:]/', rawurldecode($m[2])) ? $url : $m[1].$host.$m[3];
    }

    /**
     * Whether $url is an address to show in a profile: as isValidURL, but with letters outside
     * ASCII too, as the API accepts (nerdz-api IsValidURL). Not for the addresses the server opens.
     */
    public static function isValidLink(string $url): bool
    {
        $ascii = preg_replace('/[^\x00-\x7f]/u', 'x', $url);

        return $ascii !== null && static::isValidURL($ascii);
    }

    /**
     * Whether $zone is a time zone of the users: also the other names of a zone (US/Pacific),
     * that the API accepts and DateTimeZone::listIdentifiers() doesn't list.
     */
    public static function isValidTimezone(string $zone): bool
    {
        return in_array($zone, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true)
            && ($zone === 'UTC' || preg_match('#^(?!(?:Etc|SystemV)/)[A-Z][A-Za-z_]+/#', $zone) === 1);
    }

    /**
     * Schemes that run code or read local data where a browser opens them. The consent page
     * links to the redirect URI (to deny), so a client registered with one of them could run
     * script on this site.
     */
    private const array UNSAFE_REDIRECT_SCHEMES = ['javascript', 'vbscript', 'data', 'file', 'blob', 'about', 'filesystem'];

    /**
     * Whether $uri can be the redirect URI of an OAuth2 client (RFC 6749 3.1.2): an absolute URI
     * without a fragment. Besides http(s) it accepts the schemes of native apps (RFC 8252), such
     * as eu.nerdz.app://oauth2redirect or com.example.app:/callback, and loopback addresses such
     * as http://127.0.0.1:8080/callback.
     */
    public static function isValidRedirectURI(string $uri): bool
    {
        // the scheme (RFC 3986 3.1), then only characters a URI can hold, without "#"
        if (!preg_match('/^([a-z][a-z0-9+.-]*):[a-z0-9\-._~:\/?\[\]@!$&\'()*+,;=%]+$/iD', $uri, $m)) {
            return false;
        }

        $scheme = strtolower($m[1]);
        if (in_array($scheme, self::UNSAFE_REDIRECT_SCHEMES, true)) {
            return false;
        }

        if ($scheme === 'http' || $scheme === 'https') {
            return filter_var($uri, FILTER_VALIDATE_URL) !== false && parse_url($uri, PHP_URL_HOST);
        }

        return true;
    }

    public static function getValidImageURL($url)
    {
        $url = strip_tags(trim($url));
        $domain = System::getResourceDomain();

        if (!static::isValidURL($url)) {
            return $domain.'/static/images/invalidImgUrl.php';
        }

        // Proxy every image that's not in data\trusted-host.json
        $cache = 'nerdz_trusted'.Config\SITE_HOST;
        if (!($trusted_hosts = self::apcu_get($cache))) {
            $trusted_hosts = self::apcu_set($cache, function () {
                $txt = file_get_contents($_SERVER['DOCUMENT_ROOT'].'/data/trusted-hosts.json');

                return json_decode(preg_replace('#(/\*([^*]|[\r\n]|(\*+([^*/]|[\r\n])))*\*+/)|([\s\t](//).*)#', '', $txt), true);
            }, 86400);
        }

        // Avoid IP address (and other user info) spoofing
        $urlInfo = parse_url($url);
        // the site's own images, and the media host's: nothing to hide from our own servers
        $own = array_map(static fn ($h) => strtolower(preg_replace('/:\d+$/', '', $h)), array_filter([Config\SITE_HOST, Config\STATIC_HOST, Media::host()]));
        if (in_array(strtolower($urlInfo['host'] ?? ''), $own, true) && in_array(strtolower($urlInfo['scheme'] ?? ''), ['http', 'https'], true)) {
            return $url;
        }
        foreach ($trusted_hosts as $host) {
            if (preg_match($host['regex'], $urlInfo['host'])) {
                if (($urlInfo['scheme'] ?? '') !== 'https') {
                    // the scheme only: str_replace changed every "http" of the URL
                    return preg_replace('#^(?:https?:)?//#i', 'https://', $url);
                }

                return $url;
            }
        }
        // If here, host is not a trusted host
        return Config\CAMO_KEY === '' || Config\MEDIA_HOST === ''
            ? 'https://i0.wp.com/'.preg_replace('#^https?://|^ftp://#i', '', $url)
            // camo fetches the URL itself: the one the user wrote, not its HTML (posts are
            // stored escaped: & is &amp;). Hex and a signature: nothing in it needs escaping.
            : Camo::url(html_entity_decode($url, ENT_QUOTES, 'UTF-8'), Config\MEDIA_HOST, Config\CAMO_KEY);
    }

    /**
     * Whether $host is $domain or one of its subdomains: www.nerdz.eu is in nerdz.eu,
     * evilnerdz.eu isn't. Never for an empty domain (a local setup without one).
     */
    public static function isHostIn(string $host, ?string $domain): bool
    {
        $host = strtolower(rtrim($host, '.'));
        $domain = strtolower((string) $domain);

        return $domain !== '' && ($host === $domain || str_ends_with($host, '.'.$domain));
    }

    public static function getHMAC($message, $key)
    {
        return hash_hmac('sha1', $message, $key);
    }

    private static function getLink($name)
    {
        return str_replace(' ', '+', urlencode(html_entity_decode($name, ENT_QUOTES, 'UTF-8')));
    }

    public static function userLink($user)
    {
        return self::getLink($user).'.';
    }

    // the private messages, with the conversation with $user open (pm.js of the templates)
    public static function pmLink($user)
    {
        return 'pm.php?with='.self::getLink($user);
    }

    public static function projectLink($name)
    {
        return self::getLink($name).':';
    }

    // the output buffer of the pages: a page the minifier can't handle goes out as it is, instead
    // of a fatal error
    public static function minifyHTML($str)
    {
        try {
            return new HtmlMin()->minify($str);
        } catch (\Throwable) {
            return $str;
        }
    }

    public static function toJsonResponse($status, $message = '')
    {
        $ret = is_array($status) ? $status : ['status' => $status, 'message' => $message];

        return json_encode($ret);
    }

    public static function JSONResponse($status, $message = '')
    {
        header('Content-type: application/json; charset=utf-8');

        return static::toJsonResponse($status, $message);
    }

    public static function jsonDbResponse($msg, $otherInfo = '')
    {
        $user = new User();
        $res = $user->parseDbMessage($msg, $otherInfo);

        return static::JSONResponse($res[0], $res[1]);
    }

    public static function getSiteName()
    {
        return Config\SITE_NAME.(User::isOnMobileHost() ? 'Mobile' : '');
    }

    public static function sortByUsername($a, $b)
    {
        return (strtolower($a['username_n']) < strtolower($b['username_n'])) ? -1 : 1;
    }

    public static function actionValidator($action)
    {
        return in_array($action, ['friends', 'followers', 'following', 'interactions', 'members', 'media'])
            ? $action
            : false;
    }

    public static function in_arrayi($needle, $haystack)
    {
        return in_array(strtolower($needle), array_map(strtolower(...), $haystack));
    }

    // for startsWith & endsWith thanks https://stackoverflow.com/a/10473026/2891324

    public static function startsWith($haystack, $needle)
    {
        // search backwards starting from haystack length characters from the end
        return $needle === '' || strrpos($haystack, (string) $needle, -strlen($haystack)) !== false;
    }

    public static function endsWith($haystack, $needle)
    {
        // search forward starting from end minus needle length characters
        return $needle === '' || (($temp = strlen($haystack) - strlen($needle)) >= 0 && strpos($haystack, (string) $needle, $temp) !== false);
    }
}
