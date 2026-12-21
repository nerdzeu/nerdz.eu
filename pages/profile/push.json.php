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

require_once $_SERVER['DOCUMENT_ROOT'].'/class/Autoload.class.php';
use NERDZ\Core\Security;
use NERDZ\Core\User;
use NERDZ\Core\Utils;
use NERDZ\Core\WebPush;

// The push notifications of this browser (the service worker /push-sw.php):
//   action=key  the public key to subscribe with, or 'disabled'
//   action=add  register the subscription: endpoint, p256dh, auth
//   action=del  forget it: endpoint
$user = new User();

if (!NERDZ\Core\Security::csrfRequestControl()) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR').': token'));
}

if (!$user->isLogged()) {
    die(Utils::JSONResponse('error', 'logged_out'));
}

if (!Security::refererControl()) {
    die(Utils::JSONResponse('error', $user->lang('ERROR').': referer'));
}

$post = fn ($k) => isset($_POST[$k]) && is_string($_POST[$k]) ? trim($_POST[$k]) : '';

switch (isset($_GET['action']) ? strtolower(trim($_GET['action'])) : '') {
    case 'key':
        $key = WebPush::publicKey();
        die($key === null ? Utils::JSONResponse('error', 'disabled') : Utils::JSONResponse('ok', $key));
    case 'add':
        die(WebPush::subscribe($post('endpoint'), $post('p256dh'), $post('auth'))
            ? Utils::JSONResponse('ok', 'ok')
            : Utils::JSONResponse('error', $user->lang('ERROR')));
    case 'del':
        die(WebPush::unsubscribe($post('endpoint'))
            ? Utils::JSONResponse('ok', 'ok')
            : Utils::JSONResponse('error', $user->lang('ERROR')));
}

die(Utils::JSONResponse('error', $user->lang('ERROR')));
