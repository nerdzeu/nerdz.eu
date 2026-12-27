<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Issue;
use PHPUnit\Framework\TestCase;

/** Issue::url: the form of a new issue on GitHub, filled in with a post. */
final class IssueTest extends TestCase
{
    private const string POST = 'https://www.nerdz.eu/NERDZilla:12';

    /** @return array{title: string, body: string} */
    private static function fields(string $message): array
    {
        $url = Issue::url($message, self::POST);
        self::assertStringStartsWith('https://github.com/nerdzeu/nerdz.eu/issues/new?', $url);
        self::assertLessThan(8000, strlen($url));
        parse_str((string) parse_url($url, PHP_URL_QUERY), $fields);
        self::assertIsString($fields['title']);
        self::assertIsString($fields['body']);

        return ['title' => $fields['title'], 'body' => $fields['body']];
    }

    public function testTheTitleIsPlainAndTheBodyIsAsWritten(): void
    {
        $message = "The **search** & the #tags don't work + 100%\n\n```\na = 1\n```";
        $fields = self::fields($message);
        $this->assertSame("The search & the #tags don't work + 100% code: a = 1", $fields['title']);
        $this->assertSame(self::POST."\n\n".$message, $fields['body']);
    }

    public function testALongPostIsCut(): void
    {
        foreach (['a', 'è', '🐛'] as $char) {
            $fields = self::fields(str_repeat($char, 20000));
            $this->assertSame(121, mb_strlen($fields['title'], 'UTF-8'));
            $this->assertTrue(mb_check_encoding($fields['body'], 'UTF-8'));
            $this->assertStringStartsWith(self::POST."\n\n".$char, $fields['body']);
            $this->assertStringEndsWith($char.'…', $fields['body']);
            $this->assertGreaterThan(5900, strlen(rawurlencode($fields['body'])));
        }
    }
}
