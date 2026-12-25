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

/**
 * Fetches the URLs that users give (a shared link, the photo of a project) without letting
 * them reach what only the server can: localhost, the private networks, the metadata
 * address of the cloud (169.254.169.254). The host is resolved once and every one of its
 * addresses must be public; curl then connects to that address (CURLOPT_RESOLVE), so a
 * second DNS answer can't point elsewhere, and the redirects are followed here, each one
 * checked again.
 */
final class UrlFetcher
{
    public const int MAX_REDIRECTS = 3;
    public const int TIMEOUT = 5;
    public const array PORTS = ['http' => 80, 'https' => 443];

    /** Not global, though PHP's FILTER_FLAG_GLOBAL_RANGE accepts them. */
    private const array NOT_PUBLIC = ['224.0.0.0/4', 'ff00::/8', '64:ff9b::/96', '64:ff9b:1::/48'];

    /** @var callable(string): list<string> */
    private $resolve;

    /**
     * @param ?callable(string): list<string> $resolve the addresses of a host name (the tests
     *                                                 give their own: no DNS)
     */
    public function __construct(?callable $resolve = null, private readonly int $maxBytes = 2097152)
    {
        $this->resolve = $resolve ?? self::dns(...);
    }

    /** Whether $ip is an address of the internet, not of a private or reserved network. */
    public static function isPublicIP(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
            return false;
        }

        return !IpUtils::checkIp($ip, array_values(array_filter(
            self::NOT_PUBLIC,
            // checkIp tests an IPv4 address against IPv4 networks only, and IPv6 against IPv6
            fn ($net) => str_contains($ip, ':') === str_contains($net, ':')
        )));
    }

    /**
     * Where the server would connect for $url: its host, port and the addresses to use, or
     * null when it must not (not http or https, another port, an address that isn't public).
     *
     * @return array{host: string, port: int, ips: non-empty-list<string>}|null
     */
    public function target(string $url): ?array
    {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['host']) || empty($parts['scheme'])) {
            return null;
        }

        $scheme = strtolower($parts['scheme']);
        if (!isset(self::PORTS[$scheme])) {
            return null;
        }
        $port = $parts['port'] ?? self::PORTS[$scheme];
        if ($port !== self::PORTS[$scheme]) {
            return null;
        }

        $host = strtolower(trim($parts['host'], '[]'));
        // curl decodes the percent-encoded characters of the host: it would resolve another name,
        // not the one checked here
        if (filter_var($host, FILTER_VALIDATE_IP) === false && !preg_match('/^[a-z0-9._-]+$/D', $host)) {
            return null;
        }
        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : ($this->resolve)($host);
        if (empty($ips)) {
            return null;
        }
        foreach ($ips as $ip) {
            if (!self::isPublicIP($ip)) {
                return null;
            }
        }

        return ['host' => $host, 'port' => $port, 'ips' => $ips];
    }

    /** The absolute URL of the redirect $location of $base (RFC 3986 5.2, without the dot segments). */
    public static function resolveLocation(string $base, string $location): string
    {
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $location)) {
            return $location;
        }

        $b = parse_url($base);
        $scheme = $b['scheme'] ?? 'http';
        if (str_starts_with($location, '//')) {
            return "{$scheme}:{$location}";
        }

        $authority = "{$scheme}://".($b['host'] ?? '').(isset($b['port']) ? ":{$b['port']}" : '');
        if (str_starts_with($location, '/')) {
            return $authority.$location;
        }

        $path = $b['path'] ?? '/';
        if (str_starts_with($location, '?')) {
            return $authority.$path.$location;
        }

        return $authority.substr($path, 0, strrpos($path, '/') + 1).$location;
    }

    /**
     * GETs $url, following its redirects. With $body false only the headers are wanted: the
     * transfer stops at the first byte of the body.
     *
     * @return array{url: string, status: int, headers: array<string, string>, body: string}|null
     *                                                                                          the last response (header names in lower case, the last value of each), or
     *                                                                                          null when a URL is not allowed (target()) or the transfer failed
     */
    public function fetch(string $url, bool $body = true): ?array
    {
        for ($redirects = 0; $redirects <= self::MAX_REDIRECTS; ++$redirects) {
            if (!($target = $this->target($url))) {
                return null;
            }

            $ip = $target['ips'][0];
            $headers = [];
            $content = '';
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RESOLVE => ["{$target['host']}:{$target['port']}:".(str_contains($ip, ':') ? "[{$ip}]" : $ip)],
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROXY => '', // no proxy of the environment: it would connect, not this address
                CURLOPT_PROTOCOLS_STR => 'http,https',
                CURLOPT_CONNECTTIMEOUT => self::TIMEOUT,
                CURLOPT_TIMEOUT => self::TIMEOUT,
                CURLOPT_USERAGENT => 'NERDZ',
                CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$headers) {
                    if (preg_match('#^HTTP/#i', $line)) {
                        $headers = []; // a new response (after a 100 Continue)
                    } elseif (str_contains($line, ':')) {
                        [$name, $value] = explode(':', $line, 2);
                        $headers[strtolower(trim($name))] = trim($value);
                    }

                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION => function ($ch, $data) use (&$content, $body) {
                    if (!$body || strlen($content) + strlen($data) > $this->maxBytes) {
                        return 0; // stops the transfer
                    }
                    $content .= $data;

                    return strlen($data);
                },
            ]);
            $ok = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $error = curl_errno($ch);

            // stopped on purpose: only the headers were wanted
            if (!$ok && !($error === CURLE_WRITE_ERROR && !$body && $status > 0)) {
                return null;
            }

            if ($status >= 300 && $status < 400 && isset($headers['location'])) {
                $url = self::resolveLocation($url, $headers['location']);
                continue;
            }

            return ['url' => $url, 'status' => $status, 'headers' => $headers, 'body' => $content];
        }

        return null;
    }

    /** @return list<string> the IPv4 and IPv6 addresses of $host */
    private static function dns(string $host): array
    {
        $ips = [];
        foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $record) {
            $ips[] = $record['ip'] ?? $record['ipv6'] ?? null;
        }

        return array_values(array_filter($ips));
    }
}
