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
use NERDZ\Core\EmailVerification;
use NERDZ\Core\IpUtils;
use NERDZ\Core\Mailer;
use NERDZ\Core\Mailing;
use NERDZ\Core\PasswordReset;
use NERDZ\Core\User;
use NERDZ\Core\Db;

$user = new User();

if (!NERDZ\Core\Security::refererControl()) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR').': referer'));
}

if (!NERDZ\Core\Security::csrfControl($_POST['tok'] ?? 0)) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR').': token'));
}

if (!$user->isLogged()) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('REGISTER')));
}

require_once $_SERVER['DOCUMENT_ROOT'].'/pages/common/validateuser.php';

/**
 * Set by validateuser.php.
 *
 * @var array<string, mixed> $userData
 * @var array<string, mixed> $birth
 * @var bool $updatedPassword
 */
// A new address is used only once it is confirmed (EmailVerification): until then the account
// keeps its own, which is saved again below with the rest of the form.
$current = Db::query(
    [
        'SELECT "email" FROM users WHERE counter = :id',
        [':id' => $_SESSION['id']],
    ],
    Db::FETCH_OBJ
);
if (!$current) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR')));
}
// the same address in other letter case is the same mailbox: saved at once
$newAddress = mb_strtolower($userData['email'], 'UTF-8') !== mb_strtolower($current->email, 'UTF-8');

// the password and the address take the account: a session alone (stolen, or a computer left
// logged in) doesn't change them. Five wrong answers log the session out (User::isCurrentPassword).
if ($updatedPassword || $newAddress) {
    $currentPassword = $_POST['current_password'] ?? '';
    if (!is_string($currentPassword) || $currentPassword === '') {
        die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('CURRENT_PASSWORD').': '.$user->lang('CURRENT_PASSWORD_NEEDED')));
    }
    if (!$user->isCurrentPassword($currentPassword)) {
        die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('CURRENT_PASSWORD').': '.$user->lang('WRONG_PASSWORD')));
    }
}

if ($newAddress) {
    $taken = EmailVerification::accountOf($userData['email']);
    if ($taken !== null && $taken->counter != $_SESSION['id']) {
        die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('MAIL_EXISTS')));
    }
}

$params = [
    ':timezone' => $userData['timezone'],
    ':name' => $userData['name'],
    ':surname' => $userData['surname'],
    ':email' => $newAddress ? $current->email : $userData['email'],
    ':date' => $birth['date'],
    ':id' => $_SESSION['id'],
];

if ($updatedPassword) {
    $params[':password'] = $userData['password'];
}

$ret = Db::query(
    [
        'UPDATE users SET "timezone" = :timezone, "name" = :name,
        "surname" = :surname,"email" = :email, "birth_date" = :date
        '.($updatedPassword ? ', "password" = crypt(:password, gen_salt(\'bf\', 7))' : '').' WHERE counter = :id', $params,
    ],
    Db::FETCH_ERRSTR
);

if ($ret != Db::NO_ERRSTR) {
    die(NERDZ\Core\Utils::jsonDbResponse($ret));
}

// a new password ends every session of the account (User::checkSession): this one logs in again
if ($updatedPassword) {
    PasswordReset::deleteAll((int) $_SESSION['id']);
    EmailVerification::cancelChange((int) $_SESSION['id']);
    if (!$user->login(User::getUsername(), $userData['password'], isset($_COOKIE['nerdz_u']), $_SESSION['mark_offline'])) {
        die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR').': Login'));
    }
}

// the announcements by email (Mailing): the templates whose form has the checkbox send
// "announcements_field" too, since an unchecked checkbox sends nothing
if (isset($_POST['announcements_field'])) {
    if (!Mailing::subscribe((int) $_SESSION['id'], isset($_POST['announcements']))) {
        die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR')));
    }
}

if (!$newAddress) {
    die(NERDZ\Core\Utils::JSONResponse('error', 'OK'));
}

$ip = IpUtils::getIp();
$link = EmailVerification::startChange((int) $_SESSION['id'], $userData['email'], $ip);
if ($link === null) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR').': '.$user->lang('TRY_LATER')));
}

// the addresses and the username are stored escaped for HTML: the emails are plain text
$text = static fn (string $value): string => html_entity_decode($value, ENT_QUOTES, 'UTF-8');
$username = $text(User::getUsername());
$mailer = new Mailer();

$body = strtr($user->langText('EMAIL_CHANGE_MAIL_BODY'), [
    '{username}' => $username,
    '{site}' => Config\SITE_NAME,
    '{link}' => EmailVerification::url($link['id'], $link['token']),
]);
if (!$mailer->send($text($userData['email']), Config\SITE_NAME.' - '.$user->langText('VERIFY_YOUR_EMAIL'), $body)) {
    EmailVerification::delete($link['id']);
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR').': '.$user->lang('TRY_LATER')));
}

// the owner of the current address learns of the change, in case it is not them
$notice = strtr($user->langText('EMAIL_CHANGE_NOTICE_BODY'), [
    '{username}' => $username,
    '{site}' => Config\SITE_NAME,
    '{ip}' => $ip,
    '{email}' => $text($userData['email']),
]);
$mailer->send($text($current->email), Config\SITE_NAME.' - '.$user->langText('EMAIL_CHANGE_NOTICE_SUBJECT'), $notice);

die(NERDZ\Core\Utils::JSONResponse('ok', $user->lang('EMAIL_CHANGE_SENT')));
