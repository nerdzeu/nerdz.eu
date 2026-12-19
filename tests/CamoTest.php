<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Camo;
use PHPUnit\Framework\TestCase;

final class CamoTest extends TestCase
{
    public function testTheUrlIsSignedAndHexEncodedInThePath(): void
    {
        $url = 'http://example.com/a b.png?x=1&y=2';
        $this->assertSame(
            'https://media.example/camo/'.hash_hmac('sha1', $url, 'k').'/'.bin2hex($url),
            Camo::url($url, 'media.example', 'k'),
        );
    }

    public function testThePathDecodesBackToTheSameUrl(): void
    {
        $url = 'https://example.com/ünicode/%20?q=a+b#frag';
        $path = parse_url(Camo::url($url, 'media.example', 'k'), PHP_URL_PATH);
        [, , $digest, $hex] = explode('/', (string) $path);
        $this->assertSame($url, hex2bin($hex));
        $this->assertSame(hash_hmac('sha1', $url, 'k'), $digest);
    }

    public function testAnotherKeySignsDifferently(): void
    {
        $this->assertNotSame(Camo::url('http://e.com/i.png', 'h', 'a'), Camo::url('http://e.com/i.png', 'h', 'b'));
    }
}
