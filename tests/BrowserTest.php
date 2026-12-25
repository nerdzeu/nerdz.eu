<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// what a user agent is (matomo/device-detector)
final class BrowserTest extends TestCase
{
    public static function agents(): array
    {
        $webkit = 'AppleWebKit/537.36 (KHTML, like Gecko)';

        return [
            'Chrome on Windows' => ["Mozilla/5.0 (Windows NT 10.0; Win64; x64) {$webkit} Chrome/140.0.0.0 Safari/537.36", 'desktop', 'Chrome', 'Windows'],
            'Firefox on Linux' => ['Mozilla/5.0 (X11; Linux x86_64; rv:142.0) Gecko/20100101 Firefox/142.0', 'desktop', 'Firefox', 'GNU/Linux'],
            'Safari on a Mac' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Safari/605.1.15', 'desktop', 'Safari', 'Mac'],
            'Chrome on Android' => ["Mozilla/5.0 (Linux; Android 10; K) {$webkit} Chrome/140.0.0.0 Mobile Safari/537.36", 'mobile', 'Chrome Mobile', 'Android'],
            'an Android tablet' => ["Mozilla/5.0 (Linux; Android 10; K) {$webkit} Chrome/140.0.0.0 Safari/537.36", 'mobile', 'Chrome', 'Android'],
            'an iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.5 Mobile/15E148 Safari/604.1', 'mobile', 'Mobile Safari', 'iOS'],
            'an iPad' => ['Mozilla/5.0 (iPad; CPU OS 12_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/12.1.2 Mobile/15E148 Safari/604.1', 'mobile', 'Mobile Safari', null],
            // it gets the mobile site
            'the crawler for phones' => ["Mozilla/5.0 (Linux; Android 6.0.1; Nexus 5X Build/MMB29P) {$webkit} Chrome/140.0.0.0 Mobile Safari/537.36 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)", 'mobile', null, 'Android'],
            'none' => ['', 'desktop', 'unknown', 'unknown'],
            'not a browser' => [str_repeat('x', 100_000), 'desktop', 'unknown', 'unknown'],
        ];
    }

    #[DataProvider('agents')]
    public function testBrowser(string $userAgent, string $device, ?string $name, ?string $platform): void
    {
        $browser = new Browser($userAgent);
        $this->assertSame($device, $browser->getDevice());
        $this->assertSame($device === 'mobile', $browser->isMobile());
        $info = $browser->getArray();
        $this->assertSame(['name', 'version', 'platform', 'platver'], array_keys($info));
        if ($name !== null) {
            $this->assertSame($name, $info['name']);
        }
        if ($platform !== null) {
            $this->assertSame($platform, $info['platform']);
        }
    }
}
