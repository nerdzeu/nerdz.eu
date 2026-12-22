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

    // the strings of the page say the limits: three numbers, in every language
    public function testTheLimitsAreInEveryLanguage(): void
    {
        foreach (glob(dirname(__DIR__).'/data/langs/*/default.json') ?: [] as $file) {
            $lang = json_decode((string) file_get_contents($file), true);
            $this->assertSame(3, substr_count($lang['MEDIA_LIMITS'], '%d'), $file);
        }
    }
}
