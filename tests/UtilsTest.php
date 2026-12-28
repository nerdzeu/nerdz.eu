<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Camo;
use NERDZ\Core\Utils;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class UtilsTest extends TestCase
{
    public static function urls(): array
    {
        return [
            'http' => ['http://example.com', true],
            'https with path and query' => ['https://example.com/a/b?c=d#e', true],
            'protocol-relative' => ['//example.com/a', true],
            'javascript:' => ['javascript:alert(1)', false],
            'data:' => ['data:text/html,<script>alert(1)</script>', false],
            'ftp' => ['ftp://example.com/a', false],
            'no scheme' => ['example.com', false],
            'scheme only' => ['http://', false],
            'spaces' => ['http://exa mple.com', false],
            'empty' => ['', false],
        ];
    }

    #[DataProvider('urls')]
    public function testIsValidURL(string $url, bool $valid): void
    {
        $this->assertSame($valid, Utils::isValidURL($url));
    }

    public static function links(): array
    {
        return [
            'ASCII' => ['https://example.com/a?b=c', true],
            'accents in the path' => ['https://it.wikipedia.org/wiki/Città', true],
            'accents in the host' => ['https://città.example/', true],
            'javascript:' => ['javascript:alert("è")', false],
            'spaces' => ['https://example.com/a è', false],
            'not UTF-8' => ["https://example.com/\xE0", false],
            'empty' => ['', false],
        ];
    }

    #[DataProvider('links')]
    public function testIsValidLink(string $url, bool $valid): void
    {
        $this->assertSame($valid, Utils::isValidLink($url));
    }

    public function testIsValidURLRefusesWhatIsNotASCII(): void
    {
        // the server opens these addresses: no letters that an IDN conversion can turn into others
        $this->assertFalse(Utils::isValidURL('https://città.example/'));
    }

    public static function timezones(): array
    {
        return [
            'listed' => ['Europe/Rome', true],
            'three parts' => ['America/Argentina/Buenos_Aires', true],
            'UTC' => ['UTC', true],
            'another name of a zone, chosen in the app' => ['US/Pacific', true],
            'Etc' => ['Etc/GMT+5', false],
            'abbreviation' => ['EST', false],
            'unknown' => ['Europe/Nowhere', false],
            'empty' => ['', false],
        ];
    }

    #[DataProvider('timezones')]
    public function testIsValidTimezone(string $zone, bool $valid): void
    {
        $this->assertSame($valid, Utils::isValidTimezone($zone));
    }

    public static function redirectURIs(): array
    {
        return [
            'https' => ['https://app.example/callback', true],
            'loopback with port' => ['http://127.0.0.1:8080/callback', true],
            'native app scheme' => ['eu.nerdz.app://oauth2redirect', true],
            'private-use scheme, one slash' => ['com.example.app:/callback', true],
            'fragment' => ['https://app.example/callback#x', false],
            'javascript:' => ['javascript:alert(1)', false],
            'JavaScript:, any case' => ['JavaScript:alert(1)', false],
            'data:' => ['data:text/html,x', false],
            'relative' => ['/callback', false],
            'http without host' => ['http:/callback', false],
            'spaces' => ['https://app.example/a b', false],
            'newline' => ["https://app.example/a\n", false],
        ];
    }

    #[DataProvider('redirectURIs')]
    public function testIsValidRedirectURI(string $uri, bool $valid): void
    {
        $this->assertSame($valid, Utils::isValidRedirectURI($uri));
    }

    public function testOutsideImagesGoThroughCamo(): void
    {
        $url = 'http://e.com/a.png?x=1&y=2';
        $this->assertSame(Camo::url($url, Site::MEDIA_HOST, Site::CAMO_KEY), Utils::getValidImageURL($url));
    }

    public function testCamoGetsTheUrlNotItsStoredHtml(): void
    {
        // posts are stored escaped: camo fetched ...?x=1&amp;y=2, another URL
        $this->assertSame(
            Camo::url('http://e.com/a.png?x=1&y=2', Site::MEDIA_HOST, Site::CAMO_KEY),
            Utils::getValidImageURL(htmlspecialchars('http://e.com/a.png?x=1&y=2', ENT_QUOTES, 'UTF-8')),
        );
    }

    public function testImagesOfTrustedHostsAreDirectAndHttps(): void
    {
        $this->assertSame('https://i.imgur.com/a.png', Utils::getValidImageURL('http://i.imgur.com/a.png'));
        $this->assertSame('https://i.imgur.com/a.png', Utils::getValidImageURL('https://i.imgur.com/a.png'));
    }

    public function testOnlyTheSchemeOfATrustedImageBecomesHttps(): void
    {
        // str_replace changed every "http" of the URL
        $this->assertSame('https://i.imgur.com/http-x.png?u=http://e.com', Utils::getValidImageURL('http://i.imgur.com/http-x.png?u=http://e.com'));
        $this->assertSame('https://i.imgur.com/a.png', Utils::getValidImageURL('//i.imgur.com/a.png'));
    }

    public function testATrustedNameInsideAnotherHostIsNotTrusted(): void
    {
        $url = 'http://i.imgur.com.evil.example/a.png';
        $this->assertSame(Camo::url($url, Site::MEDIA_HOST, Site::CAMO_KEY), Utils::getValidImageURL($url));
    }

    public function testFacebookImagesAreTrustedOnlyOnItsHosts(): void
    {
        $this->assertSame('https://scontent.xx.fbcdn.net/a.jpg', Utils::getValidImageURL('https://scontent.xx.fbcdn.net/a.jpg'));
        $this->assertSame('https://fbcdn-sphotos-a.akamaihd.net/a.jpg', Utils::getValidImageURL('http://fbcdn-sphotos-a.akamaihd.net/a.jpg'));
        // fbcdn\.net$ had no ^: any host ending with "fbcdn.net" bypassed camo
        $url = 'https://evilfbcdn.net/a.jpg';
        $this->assertSame(Camo::url($url, Site::MEDIA_HOST, Site::CAMO_KEY), Utils::getValidImageURL($url));
    }

    public static function hostsInDomains(): array
    {
        return [
            'the domain' => ['nerdz.eu', 'nerdz.eu', true],
            'a subdomain' => ['www.nerdz.eu', 'nerdz.eu', true],
            'any case, a final dot' => ['WWW.Nerdz.EU.', 'nerdz.eu', true],
            'a host ending like it' => ['evilnerdz.eu', 'nerdz.eu', false],
            'the domain inside another' => ['nerdz.eu.evil.example', 'nerdz.eu', false],
            'no domain (localhost)' => ['localhost', null, false],
            'an empty domain' => ['e.com', '', false],
        ];
    }

    #[DataProvider('hostsInDomains')]
    public function testIsHostIn(string $host, ?string $domain, bool $in): void
    {
        $this->assertSame($in, Utils::isHostIn($host, $domain));
    }

    public function testAnInvalidImageUrlIsThePlaceholder(): void
    {
        $this->assertSame('https://'.Site::STATIC_HOST.'/static/images/invalidImgUrl.php', Utils::getValidImageURL('javascript:alert(1)'));
        $this->assertSame('https://'.Site::STATIC_HOST.'/static/images/invalidImgUrl.php', Utils::getValidImageURL('http://exa mple.com/a.png'));
    }

    public function testTheHmacOfOutPhpIsHmacSha1(): void
    {
        $this->assertSame(hash_hmac('sha1', 'http://e.com', 'k'), Utils::getHMAC('http://e.com', 'k'));
    }

    public function testProfileAndProjectLinks(): void
    {
        $this->assertSame('Mario+Rossi.', Utils::userLink('Mario Rossi'));
        $this->assertSame('O%27Brien.', Utils::userLink('O&#039;Brien'));
        $this->assertSame('My+Project:', Utils::projectLink('My Project'));
        $this->assertSame('a%2Fb%3Fc:', Utils::projectLink('a/b?c'));
        $this->assertSame('pm.php?with=O%27Brien', Utils::pmLink('O&#039;Brien'));
    }

    public function testStartsAndEndsWith(): void
    {
        $this->assertTrue(Utils::startsWith('nerdz.eu', 'nerdz'));
        $this->assertFalse(Utils::startsWith('nerdz.eu', 'eu'));
        $this->assertTrue(Utils::endsWith('www.nerdz.eu', 'nerdz.eu'));
        $this->assertFalse(Utils::endsWith('nerdz.eu.evil', 'nerdz.eu'));
    }

    public function testInArrayIgnoresCase(): void
    {
        $this->assertTrue(Utils::in_arrayi('PHP', ['js', 'php']));
        $this->assertFalse(Utils::in_arrayi('go', ['js', 'php']));
    }

    public function testSortByUsername(): void
    {
        $users = [['username_n' => 'zed'], ['username_n' => 'Amy'], ['username_n' => 'bob']];
        usort($users, Utils::sortByUsername(...));
        $this->assertSame(['Amy', 'bob', 'zed'], array_column($users, 'username_n'));
    }

    public function testActionValidator(): void
    {
        foreach (['friends', 'followers', 'following', 'interactions', 'members', 'media'] as $action) {
            $this->assertSame($action, Utils::actionValidator($action));
        }
        $this->assertFalse(Utils::actionValidator('../../etc/passwd'));
        $this->assertFalse(Utils::actionValidator('Friends'));
    }
}
