<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\User;
use PHPUnit\Framework\TestCase;

/** The errors of the database are escaped once */
final class DbMessageEscapeTest extends TestCase
{
    public function testTheStringsAreEscapedOnce(): void
    {
        $user = new User();
        // "You can't follow yourself", in English
        $this->assertSame(['error', $user->lang('CANT_FOLLOW_YOURSELF')], $user->parseDbMessage('ERROR:  CANT_FOLLOW_YOURSELF'));
        $this->assertStringNotContainsString('&amp;', $user->parseDbMessage('ERROR:  CANT_FOLLOW_YOURSELF')[1]);
    }
}
