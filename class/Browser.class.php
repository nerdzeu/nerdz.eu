<?php

/*
Copyright (C) 2010-2026 Paolo Galeone <nessuno@nerdz.eu>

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

use DeviceDetector\DeviceDetector;

/**
 * What a user agent is: the browser, the platform, and whether it is a phone or a tablet
 * (matomo/device-detector). It is read when it is asked for, and kept in the cache: reading the
 * expressions of the library takes much longer than using them.
 */
final class Browser
{
    // the longest user agent that is read: the longer ones are not browsers
    private const int MAX_LENGTH = 1000;

    /** @var array{name: string, version: string, platform: string, platver: string, mobile: bool}|null */
    private ?array $info = null;

    public function __construct(private readonly string $userAgent)
    {
    }

    /** A phone or a tablet. */
    public function isMobile(): bool
    {
        return $this->info()['mobile'];
    }

    /** The device, as the API calls it (users.last_mobile, users.last_desktop). */
    public function getDevice(): string
    {
        return $this->isMobile() ? 'mobile' : 'desktop';
    }

    /**
     * The names and the versions, not escaped: parts of them can come from the user agent.
     *
     * @return array{name: string, version: string, platform: string, platver: string}
     */
    public function getArray(): array
    {
        $info = $this->info();
        unset($info['mobile']);

        return $info;
    }

    /** @return array{name: string, version: string, platform: string, platver: string, mobile: bool} */
    private function info(): array
    {
        if ($this->info === null) {
            $userAgent = mb_strcut($this->userAgent, 0, self::MAX_LENGTH);
            $cache = 'browser1'.hash('xxh128', $userAgent);
            $this->info = Utils::apcu_get($cache) ?: Utils::apcu_set($cache, static fn (): array => self::detect($userAgent), 86400);
        }

        return $this->info;
    }

    /** @return array{name: string, version: string, platform: string, platver: string, mobile: bool} */
    private static function detect(string $userAgent): array
    {
        $detector = new DeviceDetector($userAgent);
        $detector->setCache(new BrowserCache());
        // a crawler that says it is a phone gets the mobile site, as a phone does
        $detector->skipBotDetection();
        $detector->parse();

        // null, or 'UNK', when unknown
        $known = static fn (mixed $value): string => is_string($value) && $value !== DeviceDetector::UNKNOWN ? $value : '';

        return [
            'name' => $known($detector->getClient('name')) ?: 'unknown',
            'version' => $known($detector->getClient('version')),
            'platform' => $known($detector->getOs('name')) ?: 'unknown',
            'platver' => $known($detector->getOs('version')),
            'mobile' => $detector->isMobile(),
        ];
    }
}
