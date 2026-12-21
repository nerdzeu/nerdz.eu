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

use NERDZ\Core\Captcha;
use NERDZ\Core\Db;
use NERDZ\Core\User;

$user = new User();

if (!NERDZ\Core\Security::csrfRequestControl()) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR').': token'));
}

if (!NERDZ\Core\Security::refererControl()) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR').': referer'));
}

if (!$user->isLogged()) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('REGISTER')));
}

$capt = new Captcha();

if (!$capt->check($_POST['captcha'] ?? '')) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('WRONG_CAPTCHA')));
}

// a session alone (stolen, or a computer left logged in) doesn't delete the account: five wrong
// answers log it out (User::isCurrentPassword)
$currentPassword = $_POST['current_password'] ?? '';
if (!is_string($currentPassword) || !$user->isCurrentPassword($currentPassword)) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('CURRENT_PASSWORD').': '.$user->lang('WRONG_PASSWORD')));
}

if (Db::NO_ERRNO != Db::query(['DELETE FROM "users" WHERE "counter" = ?', [$_SESSION['id']]], Db::FETCH_ERRNO)) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR')));
}

$motivation = !empty($_POST['motivation']) ? htmlentities($_POST['motivation'], ENT_QUOTES, 'UTF-8') : false;
if ($motivation) {
    Db::query(
        [
            'UPDATE "deleted_users" SET "motivation" = :motivation WHERE "counter" = :counter',
            [
                ':motivation' => $motivation,
                ':counter' => $_SESSION['id'],
            ],
        ],
        Db::NO_RETURN
    );
}

$user->logout();

die(NERDZ\Core\Utils::JSONResponse('ok', 'Bye :('));
