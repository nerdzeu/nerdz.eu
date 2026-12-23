<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Mailer;
use NERDZ\Core\Mailing;
use PHPUnit\Framework\TestCase;

// The emails of the mailings (tools/mailing.php): what is sent, not the database
final class MailingTest extends TestCase
{
    private static function mailing(): object
    {
        return (object) [
            'id' => 1,
            'subject_it' => 'Novità',
            'subject_en' => 'News',
            'body_it' => "# Ciao\r\n\r\nUn **annuncio**: <https://www.nerdz.eu/>",
            'body_en' => "# Hello\n\nAn **announcement** <script>alert(1)</script> [x](javascript:alert(1))",
        ];
    }

    public function testTheLanguageIsItalianOrEnglish(): void
    {
        $this->assertSame('it', Mailing::language('it'));
        $this->assertSame('en', Mailing::language('en'));
        $this->assertSame('en', Mailing::language('de'));
        $this->assertSame('en', Mailing::language(''));
    }

    public function testTheEmailOfAUserInItalian(): void
    {
        $url = Mailing::unsubscribeUrl(7, str_repeat('a', 32));
        $this->assertSame('https://'.Site::HOST.'/unsubscribe.php?tok='.str_repeat('a', 32).'&id=7', $url);

        $email = Mailing::compose(self::mailing(), 'it', 'mario&amp;co', $url);
        $this->assertSame('Novità', $email['subject']);
        // the text is the Markdown as written, with the footer: the username unescaped
        $this->assertStringStartsWith("# Ciao\n\nUn **annuncio**: <https://www.nerdz.eu/>\n\n-- \n", $email['text']);
        $this->assertStringContainsString('NERDZ TEST (mario&co)', $email['text']);
        $this->assertStringEndsWith($url."\n", $email['text']);

        $this->assertStringContainsString('<html lang="it">', $email['html']);
        $this->assertStringContainsString('<h1>Ciao</h1>', $email['html']);
        $this->assertStringContainsString('<strong>annuncio</strong>', $email['html']);
        $this->assertStringContainsString('<a href="https://www.nerdz.eu/">', $email['html']);
        $this->assertStringContainsString('(mario&amp;co)', $email['html']);
        $this->assertStringContainsString('<a href="'.htmlspecialchars($url).'">', $email['html']);
    }

    public function testAnyOtherLanguageGetsTheEnglishOneAndNoHtmlOfTheBodyPasses(): void
    {
        $email = Mailing::compose(self::mailing(), 'de', 'hans', 'https://x/');
        $this->assertSame('News', $email['subject']);
        $this->assertStringContainsString('To stop receiving announcements: https://x/', $email['text']);
        $this->assertStringContainsString('<html lang="en">', $email['html']);
        $this->assertStringNotContainsString('<script>', $email['html']);
        $this->assertStringContainsString('&lt;script&gt;', $email['html']);
        $this->assertStringNotContainsString('javascript:', $email['html']);
    }

    public function testTheHeadersOfTheOneClickUnsubscribe(): void
    {
        $token = str_repeat('b', 32);
        $this->assertSame([
            'List-Unsubscribe' => '<https://'.Site::HOST.'/pages/unsubscribe.json.php?tok='.$token.'&id=3>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ], Mailing::headers(3, $token));
    }

    public function testWithNoSenderOfTheirOwnTheMailingsUseTheOneOfTheSite(): void
    {
        // the test config.json has SES_FROM_ADDRESS and SES_REGION, not SES_MAILING_*
        $this->assertSame('NERDZ <noreply@example.com> from eu-central-1', new Mailer(mailings: true)->sender());
        $this->assertSame(new Mailer()->sender(), new Mailer(mailings: true)->sender());
    }
}
