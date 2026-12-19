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
 * URLs of the site's own static files, with a version: the static host serves
 * them with a cache time of years (nginx: expires max), so a change must change
 * the URL, or browsers and Cloudflare keep the old file.
 */
final class Assets
{
    /**
     * $domain.$path?<version>, the version being the latest modification time of
     * $path and of the $sources it is built from (api.php serves jclass.js), all
     * relative to $root. A missing file counts as 0.
     */
    public static function url(string $domain, string $root, string $path, string ...$sources): string
    {
        $version = 0;
        foreach ([$path, ...$sources] as $file) {
            $version = max($version, (int) @filemtime($root.$file));
        }

        return $domain.$path.'?'.$version;
    }
}
