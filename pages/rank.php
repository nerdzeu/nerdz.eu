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
use NERDZ\Core\Config;
use NERDZ\Core\Utils;
use NERDZ\Core\Rank;
use NERDZ\Core\Db;
use NERDZ\Core\User;

/**
 * Provided by the script that includes this file.
 *
 * @var \NERDZ\Core\User $user
 */

$mo = empty($_GET['top']);

$path = Config\SITE_HOST.($mo ? 'rank_all' : 'rank_month');

if (!($ret = Utils::apcu_get($path))) {
    $ret = Utils::apcu_set($path, function () use ($mo) {
        $un_ti = ' AND ("time" + INTERVAL \'28 days\') > NOW()';

        $res = Db::query(
            'SELECT COUNT("hcid") AS cc,"from"
            FROM "comments"
            WHERE "from" <> (SELECT counter FROM special_users WHERE role = \'DELETED\')'.(!$mo ? $un_ti : '').
            ' GROUP BY "from"
            ORDER BY cc DESC LIMIT 100',
            Db::FETCH_STMT
        );

        $rank = [];

        while (($o = $res->fetch(PDO::FETCH_OBJ))) {
            $gc = Db::query(
                [
                    'SELECT COUNT("hcid") AS cc FROM "groups_comments" WHERE "from" = :from '.(!$mo ? $un_ti : ''),
                    [
                        ':from' => $o->from,
                    ],
                ],
                Db::FETCH_OBJ
            );

            $us = User::getUsername($o->from);
            $n = $o->cc + ($gc ? $gc->cc : 0);
            $rank[$us] = $n;
        }

        asort($rank);
        $rank = array_reverse($rank, true);

        $i = 0;
        $ret = [];

        foreach ($rank as $username => $val) {
            $ret[$i]['position_n'] = $i + 1;
            $ret[$i]['username4link_n'] = Utils::userLink($username);
            $ret[$i]['username_n'] = $username;
            $ret[$i]['comments_n'] = $val;
            ++$i;
        }

        return $ret;
    }, 3600);
}

// the cache is shared by every language: level names are added here
foreach ($ret as $i => $row) {
    $ret[$i]['rank_n'] = Rank::name($user, Rank::level($row['comments_n']));
}
$vals['list_a'] = $ret;
$vals['monthly_b'] = !$mo;
$vals['lastupdate_n'] = $user->getDate(Utils::apcu_getLastModified($path));

$user->getTPL()->assign($vals);
$user->getTPL()->draw('base/rank');
