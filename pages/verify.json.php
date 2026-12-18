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

use NERDZ\Core\EmailVerification;
use NERDZ\Core\User;
use NERDZ\Core\Utils;

// The confirmation of a link of EmailVerification (the page verify.php posts it). The token
// of the link is the proof: no login, no CSRF token needed.
$user = new User();

$link = EmailVerification::find($_POST['id'] ?? null, $_POST['tok'] ?? null);
if ($link === null) {
    die(Utils::JSONResponse('error', $user->lang('VERIFY_LINK_EXPIRED')));
}

if ($link->kind === EmailVerification::KIND_REGISTER) {
    $account = EmailVerification::completeRegistration($link->id);
    if (is_string($account)) {
        die(Utils::JSONResponse('error', $user->lang($account)));
    }
    // the new account is logged in, as it was at once before the verification
    if (!$user->login($account->username, $account->auto_login_pwd, $setCookie = true, null, $autologinPassword = true)) {
        die(Utils::JSONResponse(['status' => 'ok', 'message' => $user->lang('EMAIL_VERIFIED'), 'redirect' => '/']));
    }
    die(Utils::JSONResponse(['status' => 'ok', 'message' => $user->lang('EMAIL_VERIFIED'), 'redirect' => '/home.php']));
}

$account = EmailVerification::completeChange($link->id);
if (is_string($account)) {
    die(Utils::JSONResponse('error', $user->lang($account)));
}
die(Utils::JSONResponse(['status' => 'ok', 'message' => $user->lang('EMAIL_VERIFIED'), 'redirect' => $user->isLogged() ? '/preferences.php' : '/']));
