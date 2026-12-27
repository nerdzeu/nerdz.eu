<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\OAuth2;
use PHPUnit\Framework\TestCase;

final class OAuth2Test extends TestCase
{
    // the media host (nerdzeu/nerdz-media) accepts the tokens with media:write, the scope of
    // the website's media token (OAuth2::mediaToken); the API knows it too (nerdz/config.go)
    public function testMediaScope(): void
    {
        $this->assertSame('media:write', OAuth2::MEDIA_SCOPE);
        $this->assertTrue(OAuth2::isValidScope(OAuth2::MEDIA_SCOPE));
        $this->assertTrue(OAuth2::isValidScope('media:read'));
        $this->assertSame(['OAUTH2_MEDIA_READ', 'OAUTH2_MEDIA_WRITE'], OAuth2::getScopes('media:read,write'));
    }

    // the application form describes every scope in every language
    public function testEveryScopeDescribed(): void
    {
        foreach (glob(dirname(__DIR__).'/data/langs/*/default.json') ?: [] as $file) {
            $lang = json_decode((string) file_get_contents($file), true);
            $this->assertIsArray($lang, $file);
            foreach (OAuth2::SCOPES as $scope) {
                foreach (OAuth2::PERMISSIONS as $permission) {
                    $this->assertArrayHasKey("OAUTH2_{$scope}_{$permission}", $lang, $file);
                }
            }
        }
    }

    // the page shows the secret, the database keeps its hash
    public function testNewClientSecret(): void
    {
        [$secret, $hash] = \NERDZ\Core\OAuth2Client::newSecret();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $secret);
        $this->assertSame(OAuth2::hashToken($secret), $hash);
        $this->assertNotSame($secret, \NERDZ\Core\OAuth2Client::newSecret()[0]);
    }

    // the same value as in nerdz-api (TestHashToken) and nerdz-media
    public function testHashToken(): void
    {
        $this->assertSame('sha256:ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad', OAuth2::hashToken('abc'));
    }
}
