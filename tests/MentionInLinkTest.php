<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Markdown;
use PHPUnit\Framework\TestCase;

/** A mention in the text of a link is its name: a link can not hold another link */
final class MentionInLinkTest extends TestCase
{
    public function testAMentionInALinkIsItsName(): void
    {
        $user = Markdown::render('[ask [user]admin[/user]](https://example.com/)');
        $this->assertStringContainsString('>ask admin</a>', $user);
        $this->assertStringNotContainsString('&lt;a', $user);
        $this->assertStringContainsString('>see NERDZilla</a>', Markdown::render('[see [project]NERDZilla[/project]](https://example.com/)'));
    }
}
