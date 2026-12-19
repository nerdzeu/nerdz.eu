<?php

/*
Copyright (C) 2010-2020 Paolo Galeone <nessuno@nerdz.eu>

This program is free software: you can redistribute it and/or modify
it under the terms of the GNU Affero General Public License as published by
the Free Software Foundation, either version 3 of the License, or
(at your option) any later version.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU Affero General Public License for more details.

You should have received a copy of the GNU Affero General Public License
along with this program.  If not, see <http://www.gnu.org/licenses/>.
*/

namespace NERDZ\Core;

/**
 * The calendar-day logic behind the dates the site shows. No dependencies, so it
 * can be tested on its own (tests/DatesTest.php).
 */
final class Dates
{
    /**
     * Whether $timestamp falls on the same calendar day as $now in $timezone.
     */
    public static function isSameDay(int $timestamp, int $now, string $timezone): bool
    {
        $tz = new \DateTimeZone($timezone);

        return new \DateTimeImmutable("@{$timestamp}")->setTimezone($tz)->format('Y-m-d')
            === new \DateTimeImmutable("@{$now}")->setTimezone($tz)->format('Y-m-d');
    }

    /**
     * The date of $timestamp in $timezone: $today when it is the day of $now
     * there, otherwise formatted with $format.
     */
    public static function label(int $timestamp, string $timezone, string $format, string $today, ?int $now = null): string
    {
        if (self::isSameDay($timestamp, $now ?? time(), $timezone)) {
            return $today;
        }

        return new \DateTimeImmutable("@{$timestamp}")->setTimezone(new \DateTimeZone($timezone))->format($format);
    }
}
