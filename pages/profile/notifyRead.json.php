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
use NERDZ\Core\Notification;
use NERDZ\Core\Security;
use NERDZ\Core\User;
use NERDZ\Core\Utils;

// Mark notifications as read: one (action=one: type, and hpid or from/to), or all (action=all).
// The answer is the new count of unread notifications, as notify.json.php gives it.
$user = new User();

if (!NERDZ\Core\Security::csrfRequestControl()) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR').': token'));
}

if (!$user->isLogged()) {
    die(Utils::JSONResponse('error', $user->lang('REGISTER')));
}

if (!Security::refererControl()) {
    die(Utils::JSONResponse('error', $user->lang('ERROR').': referer'));
}

$notification = new Notification();
$num = (fn ($k) => isset($_POST[$k]) && is_numeric($_POST[$k]) ? intval($_POST[$k]) : 0);

$ok = match (isset($_GET['action']) ? strtolower(trim($_GET['action'])) : '') {
    'one' => $notification->markRead(isset($_POST['type']) ? trim($_POST['type']) : '', $num('hpid'), $num('from'), $num('to')),
    'all' => $notification->markAllRead(),
    default => false,
};

if (!$ok) {
    die(Utils::JSONResponse('error', $user->lang('ERROR')));
}

die(Utils::JSONResponse('ok', $notification->count(false, true)));
