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
use NERDZ\Core\Config;
use NERDZ\Core\Captcha;
use NERDZ\Core\Db;
use NERDZ\Core\EmailVerification;
use NERDZ\Core\Mailer;
use NERDZ\Core\PasswordReset;
use NERDZ\Core\Security;
use NERDZ\Core\IpUtils;
use NERDZ\Core\Utils;

$user = new User();

if ($user->isLogged()) {
    die(Utils::JSONResponse('error', $user->lang('ERROR')));
}

$captcha = $_POST['captcha'] ?? false;
$email = isset($_POST['email']) && is_string($_POST['email']) ? trim($_POST['email']) : false;
$password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : false;
$token = $_POST['token'] ?? false;
$key = $_POST['key'] ?? false;

if ($email !== false && $captcha !== false) {
    // 1st step: the link to choose a new password, by email
    if (!$captcha) {
        die(Utils::JSONResponse('error', $user->lang('MISSING').': '.$user->lang('CAPTCHA')));
    }
    if (!new Captcha()->check($captcha)) {
        die(Utils::JSONResponse('error', $user->lang('WRONG_CAPTCHA')));
    }
    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        die(Utils::JSONResponse('error', $user->lang('MAIL_NOT_VALID')));
    }

    // The same answer whether an account uses the address or not, and whether it has too
    // many links pending: the form doesn't tell who is registered.
    $sent = Utils::JSONResponse('ok', $user->lang('RESET_MAIL_SENT'));

    $account = Db::query(
        [
            // the index uniquemail: at most one account per address, whatever its case
            'SELECT "username", "counter", "email" FROM "users" WHERE lower("email") = lower(:email)',
            // stored escaped for HTML, as validateuser.php leaves it
            [':email' => htmlspecialchars($email, ENT_QUOTES, 'UTF-8')],
        ],
        Db::FETCH_OBJ
    );
    if (!$account) {
        die($sent);
    }

    $ip = IpUtils::getIp();
    $link = PasswordReset::create((int) $account->counter, $ip);
    if ($link === null) {
        die($sent);
    }

    $body = strtr($user->langText('RESET_MAIL_BODY'), [
        '{username}' => html_entity_decode($account->username, ENT_QUOTES, 'UTF-8'),
        '{site}' => Config\SITE_NAME,
        '{ip}' => $ip,
        '{link}' => PasswordReset::url($link['id'], $link['token']),
    ]);
    // to the address of the account, not to the one typed: they may differ in case
    // (stored escaped for HTML, as validateuser.php leaves it)
    if (!new Mailer()->send(html_entity_decode($account->email, ENT_QUOTES, 'UTF-8'), Config\SITE_NAME.' - '.$user->langText('RESET_YOUR_PASSWORD'), $body)) {
        // nobody can use the link: it doesn't count among the pending ones
        PasswordReset::delete($link['id']);
        die(Utils::JSONResponse('error', $user->lang('ERROR').': '.$user->lang('TRY_LATER')));
    }

    die($sent);
}

if ($password !== false && $token !== false && $key !== false) {
    // 2nd step (the 1st one is the link opened from the email): the new password
    switch (Security::passwordControl($password)) {
        case 'PASSWORD_SHORT':
            die(Utils::JSONResponse('error', $user->lang('PASSWORD_SHORT')."\n".$user->lang('MIN_LENGTH').': '.Config\MIN_LENGTH_PASS));
        case 'PASSWORD_LONG':
            die(Utils::JSONResponse('error', $user->lang('PASSWORD_LONG')));
    }

    $account = PasswordReset::find($key, $token);
    if ($account === null) {
        die(Utils::JSONResponse('error', $user->lang('RESET_LINK_EXPIRED')));
    }

    if (Db::NO_ERRNO != Db::query(
        [
            'UPDATE "users" SET "password" = crypt(:pass, gen_salt(\'bf\', 7)) WHERE "counter" = :id',
            [
                ':pass' => $password,
                ':id' => $account->to,
            ],
        ],
        Db::FETCH_ERRNO
    )) {
        die(Utils::JSONResponse('error', $user->lang('ERROR').': '.$user->lang('TRY_LATER')));
    }

    // the password changed: no link works any more, this one included
    PasswordReset::deleteAll($account->to);
    EmailVerification::cancelChange((int) $account->to);

    if (!$user->login($account->username, $password, $setCookie = true)) {
        die(Utils::JSONResponse('error', $user->lang('ERROR').': Login'));
    }

    die(Utils::JSONResponse('ok', 'OK'));
}

die(Utils::JSONResponse('error', $user->lang('ERROR')));
