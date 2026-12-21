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
use NERDZ\Core\Pms;
use NERDZ\Core\User;

$pms = new Pms();
$user = new User();

if (!NERDZ\Core\Security::csrfRequestControl()) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR').': token'));
}

if (!$user->isLogged()) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('REGISTER')));
}

if (!NERDZ\Core\Security::refererControl()) {
    die(NERDZ\Core\Utils::JSONResponse('error', 'No SPAM/BOT'));
}

if (empty($_POST['to'])) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('SOMETHING_MISS')));
}

if (!is_string($_POST['to']) || !($toid = $user->getId(trim($_POST['to'])))) { //getId DON'T what htmlspecialchars in parameter
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('USER_NOT_FOUND')));
}

// the message is Markdown, stored as written: the renderer escapes it
foreach ($_POST as $key => &$val) {
    $val = is_string($val) ? ($key === 'message' ? trim($val) : htmlspecialchars(trim($val), ENT_QUOTES, 'UTF-8')) : '';
}
unset($val);

if (!isset($_POST['message'])) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('SOMETHING_MISS')));
}

die(NERDZ\Core\Utils::jsonDbResponse($pms->send($toid, $_POST['message'])));
