<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\User;
use PHPUnit\Framework\TestCase;

final class AuthorizedCodeTest extends TestCase
{
    // the API (oauth2.ValidAuthorizedCode in nerdz-api, TestAuthorizedCode) checks the same value:
    // keep the two in step
    public function testSameAsTheApi(): void
    {
        $this->assertSame(
            '1800000600.0b3193327e0b353cc50ca2f58997bccb2d23a8cd97e26c93072d52bcc479998f',
            User::signAuthorizedCode(1, '$2a$07$hash', '14', 'https://app.example/cb?a=1&b=2', 'base:read profile:write', 1800000600)
        );
    }

    public function testBoundToTheRequest(): void
    {
        $code = User::signAuthorizedCode(1, 'hash', '14', 'https://app.example/cb', 'base:read', 1800000600);
        foreach ([
            User::signAuthorizedCode(2, 'hash', '14', 'https://app.example/cb', 'base:read', 1800000600),
            User::signAuthorizedCode(1, 'other', '14', 'https://app.example/cb', 'base:read', 1800000600),
            User::signAuthorizedCode(1, 'hash', '15', 'https://app.example/cb', 'base:read', 1800000600),
            User::signAuthorizedCode(1, 'hash', '14', 'https://evil.example/cb', 'base:read', 1800000600),
            User::signAuthorizedCode(1, 'hash', '14', 'https://app.example/cb', 'base:write', 1800000600),
            User::signAuthorizedCode(1, 'hash', '14', 'https://app.example/cb', 'base:read', 1800000601),
        ] as $other) {
            $this->assertNotSame($code, $other);
        }
    }
}
