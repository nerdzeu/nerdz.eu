<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Markdown;
use NERDZ\Core\Utils;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The addresses of the sites with letters outside ASCII in their name */
final class AccentedHostTest extends TestCase
{
    public static function addresses(): array
    {
        return [
            'accents' => ['https://città.it/a?b=c#d', 'https://xn--citt-3na.it/a?b=c#d'],
            'percent-encoded' => ['https://citt%C3%A0.it', 'https://xn--citt-3na.it'],
            'without a scheme' => ['//città.it/a', '//xn--citt-3na.it/a'],
            'ASCII' => ['https://example.com/perché', 'https://example.com/perché'],
            'a user, a port' => ['https://città.it@example.com:8080/', 'https://città.it@example.com:8080/'],
            'an encoded user' => ['https://example.com%40città.it/', 'https://example.com%40città.it/'],
            'not a name' => ['https://citt%2Fà.it/', 'https://citt%2Fà.it/'],
            'not a site' => ['javascript://città.it/', 'javascript://città.it/'],
        ];
    }

    #[DataProvider('addresses')]
    public function testAsciiHost(string $url, string $ascii): void
    {
        $this->assertSame($ascii, Utils::asciiHost($url));
    }

    public function testLinksAndImages(): void
    {
        $href = 'href="/out.php?url='.urlencode('https://xn--citt-3na.it/a').'&amp;';
        $this->assertStringContainsString($href, Markdown::render('vedi https://città.it/a ok'));
        $this->assertStringContainsString($href, Markdown::render('[qui](https://città.it/a)'));
        $this->assertStringNotContainsString('invalidImgUrl', Markdown::render('![x](https://città.it/a.png)'));
    }
}
