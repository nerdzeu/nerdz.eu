<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\OAuth2Client;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// the descriptions of the public list of the applications: stored escaped, shown with their links
final class OAuth2ClientTest extends TestCase
{
    /** @return array<string, array{string, string}> what the owner writes, and its HTML */
    public static function descriptions(): array
    {
        $a = fn (string $url): string => '<a href="'.$url.'" rel="nofollow noopener ugc">'.$url.'</a>';

        return [
            'no address' => ['a <b>bot</b>', 'a &lt;b&gt;bot&lt;/b&gt;'],
            'an address' => ['see https://nerdz.drjest.dev', 'see '.$a('https://nerdz.drjest.dev')],
            'the end of a sentence' => ['(at https://example.com/a).', '(at '.$a('https://example.com/a').').'],
            'a query' => ['https://example.com/?a=1&b=2', $a('https://example.com/?a=1&amp;b=2')],
            'quotes' => ['"https://example.com/" \'https://example.com/x\'', '&quot;'.$a('https://example.com/').'&quot; &#039;'.$a('https://example.com/x').'&#039;'],
            'an attribute' => ['https://example.com/" onclick="alert(1)', $a('https://example.com/').'&quot; onclick=&quot;alert(1)'],
            'another scheme' => ['javascript:alert(1)', 'javascript:alert(1)'],
            'lines' => ["one\ntwo", "one<br />\ntwo"],
        ];
    }

    // the name to write to delete an application is the one its owner reads, not the escaped one
    public function testIsNameOf(): void
    {
        $client = (object) ['name' => htmlspecialchars('L\'app "R&D"', ENT_QUOTES, 'UTF-8')];
        $this->assertTrue(OAuth2Client::isNameOf($client, ' L\'app "R&D" '));
        foreach (['', 'l\'app "r&d"', $client->name, 'L\'app'] as $other) {
            $this->assertFalse(OAuth2Client::isNameOf($client, $other), $other);
        }
    }

    #[DataProvider('descriptions')]
    public function testDescribe(string $written, string $html): void
    {
        $this->assertSame($html, OAuth2Client::describe(htmlspecialchars($written, ENT_QUOTES, 'UTF-8')));
    }
}
