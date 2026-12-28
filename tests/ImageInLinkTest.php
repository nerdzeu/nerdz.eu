<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Markdown;
use PHPUnit\Framework\TestCase;

/** An image in a link keeps the link, in the lists of posts too */
final class ImageInLinkTest extends TestCase
{
    public function testASharedPageKeepsItsLinkInTheLists(): void
    {
        // what pages/profile/share.json.php writes for a web page with an image
        $html = Markdown::render('[![](https://example.com/a.png)](https://example.com/page)', true);
        $this->assertSame(1, substr_count($html, '<a '), $html);
        $this->assertStringContainsString(urlencode('https://example.com/page'), $html);
        $this->assertStringContainsString('<img ', $html);
    }

    /** A link that is not written, for its address, leaves the image with its own */
    public function testAnImageInAnInvalidLinkStillOpensInTheLists(): void
    {
        $html = Markdown::render('[![](https://example.com/a.png)](javascript:alert)', true);
        $this->assertStringContainsString('class="img_frame"', $html);
        $this->assertStringNotContainsString('javascript', $html);
        $this->assertStringNotContainsString('img_frame', Markdown::render('[![](https://example.com/a.png)](/admin.)', true));
    }

    public function testAnImageAloneStillOpensInTheLists(): void
    {
        $this->assertStringContainsString('class="img_frame"', Markdown::render('![](https://example.com/a.png)', true));
    }
}
