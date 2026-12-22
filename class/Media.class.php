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

require_once __DIR__.'/Autoload.class.php';

/**
 * The media host, nerdzeu/nerdz-media: the users upload their images and videos to its API
 * (api.nerdz.eu/v1/media, with the token of OAuth2::mediaToken), and it serves them from
 * Config\MEDIA_URL. An image is <id>.webp, a video <id>.webm with <id>.poster.webp, and every
 * file has <id>.thumb.webp; an id is 7 letters and digits.
 */
final class Media
{
    // the limits of the media host (its configuration): what the pages tell the users
    public const int MAX_IMAGE_MB = 20;
    public const int MAX_VIDEO_MB = 100;
    public const int MAX_VIDEO_SECONDS = 60;

    /** Where the files are served, without the final slash: '' when not configured. */
    public static function url(): string
    {
        return rtrim((string) Config\MEDIA_URL, '/');
    }

    /** The host of url(), lowercase: '' when not configured. */
    public static function host(): string
    {
        return strtolower((string) parse_url(self::url(), PHP_URL_HOST));
    }

    /** Whether the users can upload: the files are served, and the website can issue the token. */
    public static function enabled(): bool
    {
        return self::host() !== '' && Config\API_URL !== '' && intval(Config\STREAM_CLIENT_ID) > 0;
    }

    /** The id of the video at $url, a file of the media host (<id>.webm), or null. */
    public static function videoId(string $url): ?string
    {
        $base = self::url();
        if ($base === '' || !preg_match('#^'.preg_quote($base, '#').'/([0-9A-Za-z]{7})\.webm$#i', trim($url), $m)) {
            return null;
        }

        return $m[1];
    }
}
