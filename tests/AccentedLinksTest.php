<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Markdown;
use PHPUnit\Framework\TestCase;

/** The addresses with letters outside ASCII are links */
final class AccentedLinksTest extends TestCase
{
    public function testAnAddressWithAccentsIsLinked(): void
    {
        $href = 'href="/out.php?url='.urlencode('https://it.wikipedia.org/wiki/Perch%C3%A9').'&amp;';
        $this->assertStringContainsString($href, Markdown::render('vedi https://it.wikipedia.org/wiki/Perché ok'));
        $this->assertStringContainsString($href, Markdown::render('[perché](https://it.wikipedia.org/wiki/Perché)'));
    }

    public function testAnEncodedAddressIsNotEncodedTwice(): void
    {
        $this->assertStringContainsString(
            'href="/out.php?url='.urlencode('https://it.wikipedia.org/wiki/Perch%C3%A9?a=1&b=2').'&amp;',
            Markdown::render('https://it.wikipedia.org/wiki/Perch%C3%A9?a=1&b=2')
        );
    }
}
