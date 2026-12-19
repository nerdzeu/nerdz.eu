<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Db;
use NERDZ\Core\User;
use NERDZ\Core\Utils;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * User::parseDbMessage, the answer of every JSON endpoint that writes (Utils::jsonDbResponse):
 * whatever the database or a method answers, a JSON response, never a fatal error.
 */
final class DbMessageTest extends TestCase
{
    public static function messages(): array
    {
        return [
            'success' => [Db::NO_ERRSTR, 'ok'],
            'a language string raised by a trigger' => ['ERROR:  REGISTER', 'error'],
            // a TypeError (langText returned null) before: the text was looked up as a string
            'a foreign key' => ["ERROR:  insert or update on table \"posts\" violates foreign key constraint \"foreignkfromusers\"\nDETAIL:  Key (\"to\")=(999999) is not present in table \"users\".", 'error'],
            'a type' => ['ERROR:  invalid input syntax for type bigint: "x"', 'error'],
            'flood' => ['error: FLOOD', 'error'],
            'flood, with the time to wait' => ['ERROR:  FLOOD ~ 10 s', 'error'],
        ];
    }

    #[DataProvider('messages')]
    public function testParseDbMessage(?string $message, string $status): void
    {
        [$got, $text] = new User()->parseDbMessage($message);
        $this->assertSame($status, $got);
        $this->assertIsString($text);
    }

    public function testDatabaseErrorsAreNotShown(): void
    {
        $user = new User();
        [, $text] = $user->parseDbMessage('ERROR:  invalid input syntax for type bigint: "x"');
        $this->assertSame($user->lang('ERROR'), $text);
    }

    public function testTheStringsOfTheTriggersAreTranslated(): void
    {
        $user = new User();
        $this->assertSame(['error', $user->lang('REGISTER')], $user->parseDbMessage('ERROR:  REGISTER'));
    }

    public static function arrays(): array
    {
        return [
            // what follow(), bookmark(), lurk()... answer a guest: a TypeError (trim) before
            'a guest' => [Utils::$REGISTER_DB_MESSAGE, 'REGISTER'],
            'the generic error' => [Utils::$ERROR_DB_MESSAGE, 'ERROR'],
        ];
    }

    #[DataProvider('arrays')]
    public function testTheAnswersOfTheMethodsThatNeedALogin(array $message, string $string): void
    {
        $user = new User();
        $this->assertSame(['error', $user->lang($string)], $user->parseDbMessage($message));
    }

    public function testAFailedQueryIsNeverASuccess(): void
    {
        // what Db::query answers when there is no statement (the connection failed): it was
        // null, and null == Db::NO_ERRSTR, "OK"
        $this->assertSame('error', new User()->parseDbMessage(Db::FAILED_ERRSTR)[0]);
    }

    public function testTheGenericErrorIsAString(): void
    {
        $this->assertTrue(new User()->hasLang(Utils::$ERROR_DB_MESSAGE[1]));
    }

    public function testAMissingStringIsNotAFatalError(): void
    {
        $user = new User();
        $this->assertFalse($user->hasLang('NO_SUCH_STRING'));
        $this->assertSame('NO_SUCH_STRING', $user->langText('NO_SUCH_STRING'));
    }
}
