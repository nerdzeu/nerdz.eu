<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\UrlFetcher;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * UrlFetcher: the URLs users give (share.json.php, the photo of a project) are fetched only
 * from public addresses. No network here: a resolver of the test's own stands for the DNS.
 */
final class UrlFetcherTest extends TestCase
{
    private const array DNS = [
        'public.example' => ['93.184.215.14'],
        'public6.example' => ['2606:2800:21f:cb07:6820:80da:af6b:8b2c'],
        'localhost' => ['127.0.0.1', '::1'],
        'internal.example' => ['10.0.0.5'],
        'metadata.example' => ['169.254.169.254'],
        // one public address and one private: curl could connect to either
        'rebind.example' => ['93.184.215.14', '192.168.1.1'],
        'nowhere.example' => [],
    ];

    private static function fetcher(): UrlFetcher
    {
        return new UrlFetcher(fn (string $host): array => self::DNS[$host] ?? []);
    }

    public static function ips(): array
    {
        return [
            'IPv4' => ['93.184.215.14', true],
            'IPv6' => ['2001:4860:4860::8888', true],
            'loopback' => ['127.0.0.1', false],
            'loopback, not .1' => ['127.1.2.3', false],
            'unspecified' => ['0.0.0.0', false],
            '10/8' => ['10.1.2.3', false],
            '172.16/12' => ['172.20.0.1', false],
            '192.168/16' => ['192.168.0.10', false],
            'link-local, cloud metadata' => ['169.254.169.254', false],
            'carrier-grade NAT' => ['100.64.0.1', false],
            'multicast' => ['224.0.0.1', false],
            'broadcast' => ['255.255.255.255', false],
            'IPv6 loopback' => ['::1', false],
            'IPv6 unique local' => ['fd12:3456::1', false],
            'IPv6 link-local' => ['fe80::1', false],
            'IPv6 multicast' => ['ff02::1', false],
            'IPv4-mapped loopback' => ['::ffff:127.0.0.1', false],
            'NAT64 of loopback' => ['64:ff9b::7f00:1', false],
            'not an address' => ['localhost', false],
        ];
    }

    #[DataProvider('ips')]
    public function testIsPublicIP(string $ip, bool $public): void
    {
        $this->assertSame($public, UrlFetcher::isPublicIP($ip));
    }

    public static function urls(): array
    {
        return [
            'public host' => ['http://public.example/a.png', true],
            'public host, https' => ['https://public.example/', true],
            'public host, IPv6 only' => ['https://public6.example/', true],
            'public address' => ['http://93.184.215.14/', true],
            'explicit default port' => ['https://public.example:443/', true],
            'localhost' => ['http://localhost/', false],
            'loopback address' => ['http://127.0.0.1/', false],
            'IPv6 loopback in brackets' => ['http://[::1]/', false],
            'private network' => ['http://internal.example/', false],
            'cloud metadata' => ['http://metadata.example/latest/meta-data/', false],
            'metadata address' => ['http://169.254.169.254/latest/meta-data/', false],
            'a public and a private address' => ['http://rebind.example/', false],
            'no address' => ['http://nowhere.example/', false],
            'another port' => ['http://public.example:8080/', false],
            'https on port 80' => ['https://public.example:80/', false],
            'ftp' => ['ftp://public.example/', false],
            'file' => ['file:///etc/passwd', false],
            'gopher' => ['gopher://public.example/', false],
            'no scheme' => ['//public.example/', false],
            'not a URL' => ['http://', false],
            'userinfo before a private host' => ['http://public.example@127.0.0.1/', false],
        ];
    }

    #[DataProvider('urls')]
    public function testTarget(string $url, bool $allowed): void
    {
        $this->assertSame($allowed, self::fetcher()->target($url) !== null, $url);
    }

    public function testTargetGivesTheAddressesToConnectTo(): void
    {
        $this->assertSame(
            ['host' => 'public.example', 'port' => 80, 'ips' => ['93.184.215.14']],
            self::fetcher()->target('http://PUBLIC.example/x')
        );
        $this->assertSame(
            ['host' => '2001:4860:4860::8888', 'port' => 443, 'ips' => ['2001:4860:4860::8888']],
            self::fetcher()->target('https://[2001:4860:4860::8888]/')
        );
    }

    public function testFetchDoesNotConnectWhereItMustNot(): void
    {
        $asked = [];
        $fetcher = new UrlFetcher(function (string $host) use (&$asked): array {
            $asked[] = $host;

            return self::DNS[$host] ?? [];
        });

        $this->assertNull($fetcher->fetch('http://127.0.0.1:1/'));
        $this->assertNull($fetcher->fetch('http://metadata.example/latest/meta-data/', false));
        $this->assertSame(['metadata.example'], $asked);
    }

    public static function locations(): array
    {
        return [
            'absolute' => ['http://a.example/x/y', 'https://b.example/z', 'https://b.example/z'],
            'to a private address' => ['https://a.example/', 'http://127.0.0.1/admin', 'http://127.0.0.1/admin'],
            'scheme-relative' => ['https://a.example/x', '//b.example/z', 'https://b.example/z'],
            'absolute path' => ['https://a.example:443/x/y?q=1', '/z', 'https://a.example:443/z'],
            'relative path' => ['https://a.example/x/y', 'z', 'https://a.example/x/z'],
            'relative to the root' => ['https://a.example', 'z', 'https://a.example/z'],
            'query only' => ['https://a.example/x/y?a=1', '?b=2', 'https://a.example/x/y?b=2'],
        ];
    }

    #[DataProvider('locations')]
    public function testResolveLocation(string $base, string $location, string $expected): void
    {
        $this->assertSame($expected, UrlFetcher::resolveLocation($base, $location));
    }

    public function testARedirectIsCheckedLikeTheFirstURL(): void
    {
        // what fetch() does with a Location: resolve it, then check it with target()
        $next = UrlFetcher::resolveLocation('http://public.example/a', 'http://169.254.169.254/latest/meta-data/');
        $this->assertNull(self::fetcher()->target($next));
    }

    public function testAnEncodedHostIsRefused(): void
    {
        // curl would decode it, and resolve a name that was not checked
        $asked = [];
        $fetcher = new UrlFetcher(function (string $host) use (&$asked): array {
            $asked[] = $host;

            return ['93.184.216.34'];
        });
        $this->assertNull($fetcher->target('http://127.0.0.%31/'));
        $this->assertNull($fetcher->target('http://localhos%74/'));
        $this->assertSame([], $asked);
        $this->assertNotNull($fetcher->target('http://public.example/'));
    }
}
