<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Utils;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Utils::trimText, for the names and the other fields of the account */
final class TrimTextTest extends TestCase
{
    public static function texts(): array
    {
        return [
            'à, C3 A0' => ['Niccolà', 'Niccolà'],
            'í, C3 AD' => ['Aí', 'Aí'],
            'я, D1 8F' => ['Мария', 'Мария'],
            'spaces and controls' => ["\x00\n Rossi \t\x7F", 'Rossi'],
            'invisible ones of Latin-1' => ["\u{A0}\u{AD}Niccolà\u{A0}\u{81}", 'Niccolà'],
            'only spaces' => [" \u{A0} ", ''],
        ];
    }

    #[DataProvider('texts')]
    public function testTrimText(string $text, string $trimmed): void
    {
        $this->assertSame($trimmed, Utils::trimText($text));
    }
}
