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
use NERDZ\Core\Db;
use NERDZ\Core\Mailing;

$user = new NERDZ\Core\User();
ob_start(\NERDZ\Core\Utils::minifyHTML(...));

if (!$user->isLogged()) {
    die($user->lang('REGISTER'));
}

if (!($obj = Db::query(['SELECT * FROM "users" WHERE "counter" = ?', [$_SESSION['id']]], Db::FETCH_OBJ))) {
    die($user->lang('ERROR'));
}

$vals = [];
$vals['username_n'] = $obj->username;
$vals['name_n'] = $obj->name;
$vals['surname_n'] = $obj->surname;
$vals['timezone_n'] = $obj->timezone;
$vals['email_n'] = $obj->email;
$now = date('o');
$vals['years_a'] = array_reverse(range($now - 100, $now - 1));
$vals['months_a'] = range(1, 12);
$vals['days_a'] = range(1, 31);
$date = explode('-', $obj->birth_date);
$vals['year_n'] = $date[0];
$vals['month_n'] = $date[1];
$vals['day_n'] = $date[2];
$vals['timezones_a'] = DateTimeZone::listIdentifiers();
if (!in_array($obj->timezone, $vals['timezones_a'], true)) {
    // chosen in the app: without it, saving the form would change it
    array_unshift($vals['timezones_a'], $obj->timezone);
}
// the announcements of tools/mailing.php
$vals['announcements_b'] = !Mailing::optedOut((int) $_SESSION['id']);

$user->getTPL()->assign($vals);
$user->getTPL()->draw('preferences/account');
