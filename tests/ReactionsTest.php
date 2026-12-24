<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Reactions;
use NERDZ\Core\User;
use PHPUnit\Framework\TestCase;

// the reactions under a post or a comment: what the site writes for the templates and N.reactions
final class ReactionsTest extends TestCase
{
    private function reactions(): Reactions
    {
        return new Reactions(new User());
    }

    public function testNothingToShowAGuest(): void
    {
        $this->assertTrue(Reactions::enabled());
        $this->assertSame('', $this->reactions()->html([], 1, Reactions::POST, false, false));
    }

    public function testTheButtonsOfAUser(): void
    {
        $rows = [
            (object) ['name' => 'heart', 'media' => 'reaction-heart', 'n' => 12, 'mine' => true, 'names' => '["bob","a&amp;b\"<"]'],
            (object) ['name' => 'party_cat', 'media' => 'aB3xK9q', 'n' => 1, 'mine' => false, 'names' => '["bob"]'],
        ];
        $html = $this->reactions()->html($rows, 7, Reactions::COMMENT, true, true);
        $this->assertStringContainsString('<div class="reactions" data-id="7" data-type="project" data-comment="1">', $html);
        $this->assertStringContainsString('class="reaction mine" data-name="heart" aria-pressed="true"', $html);
        // the names are escaped, once: they are stored escaped
        $this->assertStringContainsString('title=":heart: bob, a&amp;b&quot;&lt; ', $html);
        $this->assertStringContainsString('10', $html);
        $this->assertStringContainsString('class="reaction" data-name="party_cat" aria-pressed="false" title=":party_cat: bob"', $html);
        $this->assertStringContainsString('src="'.Site::MEDIA_URL.'/aB3xK9q.webp"', $html);
        $this->assertStringContainsString('srcset="'.Site::MEDIA_URL.'/aB3xK9q.thumb.webp"', $html);
        $this->assertStringContainsString('class="reaction-add"', $html);
        // the templates look for the first span of a message
        $this->assertStringNotContainsString('<span', $html);
    }

    public function testAPrivateMessage(): void
    {
        $html = $this->reactions()->html([], 9, Reactions::PM, false, true);
        $this->assertStringContainsString('<div class="reactions" data-id="9" data-type="pm">', $html);
        $this->assertStringContainsString('class="reaction-add"', $html);
    }

    public function testAGuestCanOnlyLook(): void
    {
        $rows = [(object) ['name' => 'heart', 'media' => 'reaction-heart', 'n' => 1, 'mine' => false, 'names' => '["bob"]']];
        $html = $this->reactions()->html($rows, 7, Reactions::POST, false, false);
        $this->assertStringContainsString('data-type="profile">', $html);
        $this->assertStringContainsString(' disabled>', $html);
        $this->assertStringNotContainsString('reaction-add', $html);
    }
}
