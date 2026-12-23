<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Comments;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Comments::replaceQuotes, the tags [quote=<hcid>|u]: the same cases as nerdz-api's TestReplaceQuotes. */
final class QuoteTagsTest extends TestCase
{
    public static function messages(): array
    {
        return [
            ["[quote=1|u] a [QUOTE=2|P]", "<1 false> a <2 true>"],
            ["no tags\n\n\n\nhere ", "no tags\n\n\n\nhere "],
            ["`[quote=1|u]`", "`[quote=1|u]`"],
            ["``a ` [quote=1|u]`` [quote=2|u]", "``a ` [quote=1|u]`` <2 false>"],
            ["`two\nlines [quote=1|u]`", "`two\nlines [quote=1|u]`"],
            ["```\n[quote=1|u]\n```\n[quote=2|u]", "```\n[quote=1|u]\n```\n<2 false>"],
            ["~~~ php\nx\n\n[quote=1|p]\n~~~", "~~~ php\nx\n\n[quote=1|p]\n~~~"],
            ["```\nnever closed\n[quote=1|u]", "```\nnever closed\n[quote=1|u]"],
            ["> ```\n> [quote=1|u]\n> ```\n\n[quote=2|u]", "> ```\n> [quote=1|u]\n> ```\n\n<2 false>"],
            ["- a\n\n  ```\n  [quote=1|u]\n  ```", "- a\n\n  ```\n  [quote=1|u]\n  ```"],
            ["a\n\n    [quote=1|u]\n\nb [quote=2|u]", "a\n\n    [quote=1|u]\n\nb <2 false>"],
            ["a ` lone backtick [quote=1|u]", "a ` lone backtick <1 false>"],
            ["\\`[quote=1|u]\\`", "\\`<1 false>\\`"],
            ["```[quote=1|u]\nx\n```", "```[quote=1|u]\nx\n```"],
            ["è `è [quote=1|u]` è [quote=2|u]", "è `è [quote=1|u]` è <2 false>"],
            ["[commentquote=x]\n`[quote=1|u]`\n[/commentquote]\n", "[commentquote=x]\n`[quote=1|u]`\n[/commentquote]\n"],
        ];
    }

    #[DataProvider('messages')]
    public function testTheTagsAreReplacedButInCode(string $message, string $expected): void
    {
        $this->assertSame($expected, self::replace($message));
    }

    public function testTenOfEachKindAtMost(): void
    {
        $this->assertSame(
            str_repeat('<1 false>', 10).str_repeat('<2 true>', 10).'`[quote=1|u]`',
            self::replace(str_repeat('[quote=1|u]', 12).str_repeat('[quote=2|p]', 12).'`[quote=1|u]`')
        );
    }

    private static function replace(string $message): string
    {
        return Comments::replaceQuotes($message, fn (string $hcid, bool $project): string => "<{$hcid} ".($project ? 'true' : 'false').'>');
    }
}
