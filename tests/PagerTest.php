<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Pager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// the pages of the lists: the one asked for, and the links to the others
final class PagerTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($_GET['page']);
    }

    public static function pages(): array
    {
        return [
            'the first' => [null, 45, 1, 3, 0],
            'the last' => ['3', 45, 3, 3, 40],
            'too far' => ['99', 45, 3, 3, 40],
            'zero' => ['0', 45, 1, 3, 0],
            'a full last page' => ['2', 40, 2, 2, 20],
            'an empty list' => ['2', 0, 1, 1, 0],
            'not a number' => ['1; DROP TABLE users', 45, 1, 3, 0],
            'an array' => [['2'], 45, 1, 3, 0],
            'a huge number' => [str_repeat('9', 40), 45, 3, 3, 40],
        ];
    }

    #[DataProvider('pages')]
    public function testPage(mixed $asked, int $total, int $page, int $pages, int $offset): void
    {
        $_GET['page'] = $asked;
        $pager = new Pager($total);
        $this->assertSame([$page, $pages], [$pager->page, $pager->pages]);
        $this->assertSame(" LIMIT 20 OFFSET {$offset}", $pager->sql());
    }

    public function testTheLinksKeepTheOtherParameters(): void
    {
        $_GET['page'] = '2';
        $vals = new Pager(60)->vals(['project' => '1', 'q' => 'a&b"', 'asc' => '']);
        $this->assertSame('?project=1&amp;q=a%26b%22', $vals['prev_url_n']);
        $this->assertSame('?project=1&amp;q=a%26b%22&amp;page=3', $vals['next_url_n']);
        $_GET['page'] = '3';
        $this->assertSame('', new Pager(60)->vals()['next_url_n']);
        $this->assertSame('?', Pager::url([]));
    }
}
