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
use NERDZ\Core\User;

$user = new User();

if ($user->isLogged()) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ALREADY_LOGGED')));
}

if (!NERDZ\Core\Security::refererControl()) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR').': referer'));
}

if (!NERDZ\Core\Security::csrfControl($_POST['tok'] ?? 0)) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR').': token'));
}

$username = isset($_POST['username']) ? htmlspecialchars(trim($_POST['username']), ENT_QUOTES, 'UTF-8') : false;
$pass = $_POST['password'] ?? false;

if (!$username || !$pass) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('INSERT_USER_PASS')));
}

if (is_numeric($username) || filter_var($username, FILTER_VALIDATE_EMAIL)) {
    $username = User::getUsername($username);
}

if (!$username) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('WRONG_USER_OR_PASSWORD')));
}

$ip = NERDZ\Core\IpUtils::getIp();
if (NERDZ\Core\LoginLimit::exceeded($username, $ip)) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR').': '.$user->lang('TRY_LATER')));
}

if ($user->login($username, $pass, isset($_POST['setcookie']), isset($_POST['offline']))) {
    NERDZ\Core\LoginLimit::succeeded($username, $ip);
    if (isset($_GET['redirect']) && is_string($_GET['redirect'])) {
        // Handle oauth2/authorize endpoint.
        // Send a jsonReponse to the client, in order to redirect back to the autorization endpoint
        if ($_GET['redirect'] === '/oauth2/authorize.php') {
            header('Content-type: application/json; charset=utf-8');
            die(NERDZ\Core\Utils::toJsonResponse([
                'status' => 'ok',
                'message' => $user->lang('LOGIN_OK'),
                'redirect' => $_GET['redirect'],
            ]));
        }
    }
    die(NERDZ\Core\Utils::JSONResponse('ok', $user->lang('LOGIN_OK')));
}

NERDZ\Core\LoginLimit::failed($username, $ip);
die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('WRONG_USER_OR_PASSWORD')));
