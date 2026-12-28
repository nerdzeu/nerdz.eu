<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Markdown;
use NERDZ\Core\Utils;
use PHPUnit\Framework\TestCase;

/** The scheme of an address is case insensitive */
final class UppercaseSchemeTest extends TestCase
{
    public function testTheSchemeInUppercaseIsValid(): void
    {
        $this->assertTrue(Utils::isValidURL('Https://example.com/a'));
        $this->assertTrue(Utils::isValidURL('HTTP://example.com/a'));
        $this->assertFalse(Utils::isValidURL('Javascript://example.com/a'));
        $this->assertFalse(Utils::isValidURL('Ftp://example.com/a'));
    }

    public function testLinksAndImages(): void
    {
        $this->assertStringContainsString('<a href=', Markdown::render('Https://example.com/a'));
        $this->assertStringNotContainsString('invalidImgUrl', Markdown::render('![x](Https://example.com/a.png)'));
    }
}
