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

use DeviceDetector\Cache\CacheInterface;

/** The expressions of matomo/device-detector, in APCu. Their names have the version of the library. */
final class BrowserCache implements CacheInterface
{
    public function fetch(string $id)
    {
        return apcu_fetch($id);
    }

    public function contains(string $id): bool
    {
        return (bool) apcu_exists($id);
    }

    public function save(string $id, $data, int $lifeTime = 0): bool
    {
        return (bool) apcu_store($id, $data, $lifeTime);
    }

    public function delete(string $id): bool
    {
        return (bool) apcu_delete($id);
    }

    /** Not used: APCu is of the whole site. */
    public function flushAll(): bool
    {
        return false;
    }
}
