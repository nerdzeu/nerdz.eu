<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Markdown\Embeds;
use NERDZ\Core\Media;
use PHPUnit\Framework\TestCase;

// the media host (nerdzeu/nerdz-media): where its files are, and what a link to its videos is
final class MediaTest extends TestCase
{
    public function testUrlAndHost(): void
    {
        $this->assertSame(Site::MEDIA_URL, Media::url());
        $this->assertSame('i.nerdz.test', Media::host());
        // the website's tokens are not configured in the tests (STREAM_CLIENT_ID 0): no uploads
        $this->assertFalse(Media::enabled());
    }

    public function testVideoId(): void
    {
        $this->assertSame('aB3xK9q', Media::videoId(Site::MEDIA_URL.'/aB3xK9q.webm'));
        $this->assertSame('aB3xK9q', Media::videoId(' '.Site::MEDIA_URL.'/aB3xK9q.webm '));
        foreach ([
            Site::MEDIA_URL.'/aB3xK9q.webp',
            Site::MEDIA_URL.'/aB3xK9qq.webm',
            Site::MEDIA_URL.'/aB3-K9q.webm',
            Site::MEDIA_URL.'/aB3xK9q.webm?autoplay',
            'https://evil.example/aB3xK9q.webm',
            'https://i.nerdz.test.evil.example/aB3xK9q.webm',
            'http://evil.example/'.Site::MEDIA_URL.'/aB3xK9q.webm',
        ] as $url) {
            $this->assertNull(Media::videoId($url), $url);
        }
        $this->assertSame(['nerdz', 'aB3xK9q'], Embeds::identify(Site::MEDIA_URL.'/aB3xK9q.webm'));
        $this->assertSame(Site::MEDIA_URL.'/aB3xK9q.webm', Embeds::url('nerdz', 'aB3xK9q'));
    }

    // a profile picture (users.avatar): a file of the media host, its default one, or Gravatar's (null)
    public function testAvatarUrl(): void
    {
        $this->assertSame(Site::MEDIA_URL.'/aB3xK9q.64.webp', Media::avatarUrl('aB3xK9q', 64));
        $this->assertSame(Site::MEDIA_URL.'/avatar.256.webp', Media::avatarUrl('avatar', 256));
        foreach (['', 'aB3xK9', 'aB3xK9qq', '../aB3x', "aB3xK9q\n", '"><b>aB'] as $avatar) {
            $this->assertNull(Media::avatarUrl($avatar, 64), $avatar);
        }
    }

    // the post of a file of the user's media tab: a board's post, or a project's
    public function testPostLink(): void
    {
        $this->assertSame('/tester.12', Media::postLink((object) ['grp' => false, 'dest' => 'tester', 'pid' => 12]));
        $this->assertSame('/compilers:3', Media::postLink((object) ['grp' => true, 'dest' => 'compilers', 'pid' => 3]));
    }

    // no database in the tests: no media table, nothing to show (and no error)
    public function testPublicListRefusesABadCursor(): void
    {
        $this->assertSame([[], false], Media::publicList(1, 0, [], '../x'));
    }

    // the strings of the page say the limits: three numbers, in every language
    public function testTheLimitsAreInEveryLanguage(): void
    {
        foreach (glob(dirname(__DIR__).'/data/langs/*/default.json') ?: [] as $file) {
            $lang = json_decode((string) file_get_contents($file), true);
            $this->assertSame(3, substr_count($lang['MEDIA_LIMITS'], '%d'), $file);
            $this->assertSame(1, substr_count($lang['AVATAR_HINT'], '%d'), $file);
        }
    }
}
