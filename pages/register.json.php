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
use NERDZ\Core\Mailer;
use NERDZ\Core\System;
use NERDZ\Core\User;
use NERDZ\Core\Captcha;
use NERDZ\Core\IpUtils;

$user = new User();
$cptcka = new Captcha();
$captcha = $_POST['captcha'] ?? false;

if (!$captcha) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('MISSING').': '.$user->lang('CAPTCHA')));
}

if (!$cptcka->check($captcha)) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('WRONG_CAPTCHA')));
}

if ($user->isLogged()) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ALREADY_LOGGED')));
}

require_once $_SERVER['DOCUMENT_ROOT'].'/pages/common/validateuser.php';

/**
 * Set by validateuser.php.
 *
 * @var array<string, mixed> $userData
 * @var array<string, mixed> $birth
 */

// The account is created only once its address is confirmed (EmailVerification): the answer
// says to open the email, and "pending" tells the page not to reload as for a login.
$pending = NERDZ\Core\Utils::JSONResponse(['status' => 'ok', 'message' => $user->lang('REGISTER_MAIL_SENT'), 'pending' => true]);

if (EmailVerification::usernameTaken($userData['username'], $userData['email'])) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('USERNAME_EXISTS')));
}

$ip = IpUtils::getIp();
// validateuser.php escapes the values for HTML, as they are stored: the email is plain text
$text = static fn (string $value): string => html_entity_decode($value, ENT_QUOTES, 'UTF-8');
$address = $text($userData['email']);

if (($account = EmailVerification::accountOf($userData['email'])) !== null) {
    // The address already has an account: its owner is told, and the form answers as for a
    // new address, so that it doesn't tell who is registered.
    $body = strtr($user->langText('REGISTER_EXISTING_MAIL_BODY'), [
        '{username}' => $text($account->username),
        '{site}' => Config\SITE_NAME,
        '{ip}' => $ip,
        '{link}' => System::getScheme().'://'.Config\SITE_HOST.'/reset.php',
    ]);
    new Mailer()->send($text($account->email), Config\SITE_NAME.' - '.$user->langText('REGISTER'), $body);
    die($pending);
}

$link = EmailVerification::startRegistration(
    $userData,
    $birth['date'],
    $user->getLanguage(),
    $ip,
    isset($_SERVER['HTTP_USER_AGENT']) ? htmlspecialchars($_SERVER['HTTP_USER_AGENT'], ENT_QUOTES, 'UTF-8') : ''
);
if ($link === null) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR').': '.$user->lang('TRY_LATER')));
}

$body = strtr($user->langText('REGISTER_MAIL_BODY'), [
    '{username}' => $text($userData['username']),
    '{site}' => Config\SITE_NAME,
    '{link}' => EmailVerification::url($link['id'], $link['token']),
]);
if (!new Mailer()->send($address, Config\SITE_NAME.' - '.$user->langText('VERIFY_YOUR_EMAIL'), $body)) {
    // nobody can confirm it: the username is free again
    EmailVerification::delete($link['id']);
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR').': '.$user->lang('TRY_LATER')));
}

die($pending);
