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
 * URLs of the camo image proxy (media host, /camo/). No configuration here:
 * the callers pass the host and the key, so it can be unit tested.
 */
final class Camo
{
    /**
     * https://<host>/camo/<hmac>/<hex of $url>: the form both atmos/camo and
     * go-camo understand (go-camo has no ?url= form).
     */
    public static function url(string $url, string $host, string $key): string
    {
        return 'https://'.$host.'/camo/'.hash_hmac('sha1', $url, $key).'/'.bin2hex($url);
    }
}
