<?php

namespace NERDZ\Core\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every language has every string of English: a missing one shows its key (User::langText)
 * and fills the error log, on every page that uses it. The templates' own strings
 * (tpl/<n>/langs/<language>/json) too.
 */
final class LanguagesTest extends TestCase
{
    /** @return array<string, array{string, string}> the English file and another language's */
    public static function files(): array
    {
        $repo = dirname(__DIR__);
        $cases = [];
        foreach (['data/langs/%s/default.json', 'tpl/0/langs/%s/json/default.json', 'tpl/1/langs/%s/json/default.json'] as $pattern) {
            $english = sprintf($pattern, 'en');
            if (!is_file("{$repo}/{$english}")) {
                continue; // a template not checked out
            }
            foreach (glob($repo.'/'.sprintf($pattern, '*')) ?: [] as $file) {
                $file = substr($file, strlen($repo) + 1);
                if ($file !== $english) {
                    $cases[$file] = [$english, $file];
                }
            }
        }

        return $cases;
    }

    /** @return array<string, mixed> */
    private static function strings(string $file): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__).'/'.$file), true, flags: JSON_THROW_ON_ERROR);
    }

    #[DataProvider('files')]
    public function testEveryStringOfEnglishIsTranslated(string $english, string $file): void
    {
        $missing = array_keys(array_diff_key(self::strings($english), self::strings($file)));
        $this->assertSame([], $missing, "{$file} lacks strings of {$english}");
    }

    #[DataProvider('files')]
    public function testNoStringIsEmpty(string $english, string $file): void
    {
        $empty = array_keys(array_filter(self::strings($file), fn ($text) => !is_string($text) || trim($text) === ''));
        $this->assertSame([], $empty, "{$file} has empty strings");
    }
}
