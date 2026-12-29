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
require_once $_SERVER['DOCUMENT_ROOT'].'/class/Autoload.class.php';
use NERDZ\Core\Trend;
use NERDZ\Core\Utils;
use NERDZ\Core\Config;

if (!isset($user)) {
    die('$user required');
}

$func = function () use ($user) {
    $vals = [];
    $cache = 'trending'.Config\SITE_HOST;
    if (!($trends = Utils::apcu_get($cache))) {
        $trends = Utils::apcu_set($cache, function () {
            $trend = new Trend();
            $ret = [];
            $ret['trending'] = $trend->getTrending();
            $ret['newest'] = $trend->getNewest();

            return $ret;
        }, 300);
    }

    $vals['trending_a'] = $trends['trending'];
    $vals['newest_a'] = $trends['newest'];
    $user->getTPL()->assign($vals);
};

$func();
