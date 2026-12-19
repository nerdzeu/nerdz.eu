<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Dates;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DatesTest extends TestCase
{
    private const string ROME = 'Europe/Rome';
    private const string FORMAT = 'd/m/Y, H:i';

    private static function at(string $time, string $timezone = self::ROME): int
    {
        return new \DateTimeImmutable($time, new \DateTimeZone($timezone))->getTimestamp();
    }

    public function testTodayIsTheLabel(): void
    {
        $this->assertSame('Today', Dates::label(self::at('2026-12-19 08:00'), self::ROME, self::FORMAT, 'Today', self::at('2026-12-19 21:00')));
    }

    public function testAnotherDayIsTheFormattedDateInTheUsersTimezone(): void
    {
        $this->assertSame('18/12/2026, 14:55', Dates::label(self::at('2026-12-18 14:55'), self::ROME, self::FORMAT, 'Today', self::at('2026-12-19 10:00')));
    }

    public function testAfterTheUsersMidnightButBeforeUtcsIsToday(): void
    {
        // 00:30 in Rome is still the 18th in UTC: the day is the user's
        $post = self::at('2026-12-19 00:30');
        $now = self::at('2026-12-19 10:00');
        $this->assertNotSame(gmdate('Y-m-d', $post), gmdate('Y-m-d', $now));
        $this->assertSame('Today', Dates::label($post, self::ROME, self::FORMAT, 'Today', $now));
    }

    public function testBeforeTheUsersMidnightIsNotTodayEvenIfItIsInUtc(): void
    {
        // 23:30 on the 18th and 00:30 on the 19th in Rome are both the 18th in UTC
        $post = self::at('2026-12-18 23:30');
        $now = self::at('2026-12-19 00:30');
        $this->assertSame(gmdate('Y-m-d', $post), gmdate('Y-m-d', $now));
        $this->assertSame('18/12/2026, 23:30', Dates::label($post, self::ROME, self::FORMAT, 'Today', $now));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function timezones(): iterable
    {
        foreach (['UTC', self::ROME, 'America/Los_Angeles', 'Asia/Tokyo', 'Pacific/Kiritimati'] as $tz) {
            yield $tz => [$tz];
        }
    }

    /**
     * The templates tell a post from today with date('dmy'), which uses the default
     * timezone: User sets it to the user's, and then they agree with Dates, hour by hour.
     */
    #[DataProvider('timezones')]
    public function testTheTemplatesTodayCheckAgreesOnceTheDefaultTimezoneIsTheUsers(string $timezone): void
    {
        $previous = date_default_timezone_get();
        date_default_timezone_set($timezone);
        try {
            $now = self::at('2026-12-19 12:00', 'UTC');
            for ($hours = -48; $hours <= 48; ++$hours) {
                $post = $now + $hours * 3600;
                $this->assertSame(
                    Dates::isSameDay($post, $now, $timezone),
                    date('dmy', $now) == date('dmy', $post),
                    "{$hours}h from now in {$timezone}"
                );
            }
        } finally {
            date_default_timezone_set($previous);
        }
    }
}
