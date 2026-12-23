<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Captcha;
use NERDZ\Core\IpUtils;
use NERDZ\Core\System;
use NERDZ\Core\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The cookies, the "remember me" token, the captcha and the client's address: what a login
 * and the forms without one rely on.
 */
final class SessionSecurityTest extends TestCase
{
    private const string HASH = '$2a$07$abcdefghijklmnopqrstuuYyMbW5Cwc1Gr2m2b7FKhH6V0D3oZ3xK';

    public function testTheCookiesAreForScriptsOfNoSiteAndOnlyOverHttps(): void
    {
        $options = System::cookieOptions(123);
        $this->assertSame(123, $options['expires']);
        $this->assertSame('/', $options['path']);
        $this->assertSame(Site::HOST, $options['domain']); // www and mobile: the common domain
        $this->assertTrue($options['secure']); // SITE_SCHEME: https by default
        $this->assertTrue($options['httponly']);
        $this->assertSame('Lax', $options['samesite']);
    }

    public function testTheTokenIsKeyed(): void
    {
        $token = User::autoLoginToken(1, self::HASH, 'key');
        $this->assertSame(hash_hmac('sha256', '1:'.self::HASH, 'key'), $token);
        $this->assertNotSame($token, User::autoLoginToken(1, self::HASH, 'another key'));
        $this->assertNotSame($token, User::autoLoginToken(2, self::HASH, 'key'), 'another account, the same hash');
        $this->assertNotSame($token, User::autoLoginToken(1, self::HASH.'x', 'key'), 'a new password');
    }

    public function testWithoutAKeyTheTokenIsTheOldOne(): void
    {
        $this->assertSame(md5(self::HASH), User::autoLoginToken(1, self::HASH, ''));
        $this->assertTrue(User::isAutoLoginToken(md5(self::HASH), 1, self::HASH, ''));
    }

    public function testTheTokenIsChecked(): void
    {
        $token = User::autoLoginToken(1, self::HASH, 'key');
        $this->assertTrue(User::isAutoLoginToken($token, 1, self::HASH, 'key'));
        $this->assertFalse(User::isAutoLoginToken($token, 2, self::HASH, 'key'));
        $this->assertFalse(User::isAutoLoginToken($token, 1, self::HASH.'x', 'key'));
        $this->assertFalse(User::isAutoLoginToken('', 1, self::HASH, 'key'));
    }

    public function testTheOldTokensWorkUntilTheyAreReplaced(): void
    {
        $until = strtotime(User::LEGACY_AUTOLOGIN_UNTIL);
        $this->assertTrue(User::isAutoLoginToken(md5(self::HASH), 1, self::HASH, 'key', $until - 1));
        $this->assertFalse(User::isAutoLoginToken(md5(self::HASH), 1, self::HASH, 'key', $until));
    }

    public function testThePreviousKeyWorksUntilItsDate(): void
    {
        $old = User::autoLoginToken(1, self::HASH, 'old key');
        $until = strtotime('2027-01-22');
        $this->assertTrue(User::isAutoLoginToken($old, 1, self::HASH, 'new key', $until - 1, 'old key', '2027-01-22'));
        $this->assertFalse(User::isAutoLoginToken($old, 1, self::HASH, 'new key', $until, 'old key', '2027-01-22'), 'after its date');
        $this->assertFalse(User::isAutoLoginToken($old, 1, self::HASH, 'new key', $until - 1, 'old key', ''), 'without a date');
        $this->assertFalse(User::isAutoLoginToken($old, 1, self::HASH, 'new key', $until - 1, '', '2027-01-22'), 'without a key');
        $this->assertFalse(User::isAutoLoginToken($old, 1, self::HASH, 'new key', $until - 1, 'old key', 'not a date'));
        $this->assertFalse(User::isAutoLoginToken($old, 1, self::HASH.'x', 'new key', $until - 1, 'old key', '2027-01-22'), 'a new password');
        // the cookies of the new key, as always
        $this->assertTrue(User::isAutoLoginToken(User::autoLoginToken(1, self::HASH, 'new key'), 1, self::HASH, 'new key', $until - 1, 'old key', '2027-01-22'));
    }

    public function testACaptchaIsGoodForOneAnswer(): void
    {
        $captcha = new Captcha();

        $_SESSION['captcha'] = 'Ab3dE';
        $this->assertTrue($captcha->check('Ab3dE'));
        $this->assertFalse($captcha->check('Ab3dE'), 'the same answer again');

        $_SESSION['captcha'] = 'Ab3dE';
        $this->assertFalse($captcha->check('wrong'));
        $this->assertFalse($captcha->check('Ab3dE'), 'after a wrong answer');
    }

    public function testACaptchaIsComparedAsText(): void
    {
        $captcha = new Captcha();
        $_SESSION['captcha'] = 'abcde';
        $this->assertFalse($captcha->check('ABCDE'));
        $_SESSION['captcha'] = 'abcde';
        $this->assertFalse($captcha->check(['abcde']));
        unset($_SESSION['captcha']);
        $this->assertFalse($captcha->check(''));
    }

    public static function forwarded(): array
    {
        $proxy = ['172.21.0.1'];

        return [
            // header, trusted proxies, REMOTE_ADDR: the client
            'the client, then our proxy' => ['203.0.113.7', $proxy, '172.21.0.1', '203.0.113.7'],
            'a client that writes the header itself' => ['1.2.3.4, 203.0.113.7', $proxy, '172.21.0.1', '203.0.113.7'],
            'two trusted proxies' => ['203.0.113.7, 172.21.0.1', $proxy, '172.21.0.1', '203.0.113.7'],
            'a network of proxies' => ['203.0.113.7, 10.0.0.2', ['10.0.0.0/8'], '10.0.0.1', '203.0.113.7'],
            'IPv6' => ['2001:db8::1', $proxy, '172.21.0.1', '2001:db8::1'],
            'spaces' => [' 203.0.113.7 ,  ', $proxy, '172.21.0.1', '172.21.0.1'],
            'not an address' => ['<script>', $proxy, '172.21.0.1', '172.21.0.1'],
            'no header' => ['', $proxy, '172.21.0.1', '172.21.0.1'],
            'only proxies' => ['172.21.0.1', $proxy, '172.21.0.1', '172.21.0.1'],
        ];
    }

    #[DataProvider('forwarded')]
    public function testTheClientOfAForwardedRequest(string $header, array $trusted, string $remote, string $client): void
    {
        $this->assertSame($client, IpUtils::forwardedFor($header, $trusted, $remote));
    }
}
