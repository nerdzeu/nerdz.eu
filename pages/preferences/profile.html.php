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
use NERDZ\Core\Media;
use NERDZ\Core\User;

$user = new User();
ob_start(\NERDZ\Core\Utils::minifyHTML(...));

if (!$user->isLogged()) {
    die($user->lang('REGISTER'));
}

if (!($obj = Db::query(['SELECT * FROM "profiles" WHERE "counter" = ?', [$_SESSION['id']]], Db::FETCH_OBJ))) {
    die($user->lang('ERROR'));
}

$vals = [];
// the profile picture, changed at once by its own buttons, not by the form (.avatar-box, N.media)
$vals['canchangeavatar_b'] = Media::enabled();
$vals['avatar256_n'] = $user->getAvatar($_SESSION['id'], 256);
$vals['avatardefault_b'] = $user->hasDefaultAvatar($_SESSION['id']);
$vals['avatarhint_n'] = sprintf($user->lang('AVATAR_HINT'), Media::MAX_IMAGE_MB);
$vals['interests_a'] = $user->getInterests($_SESSION['id']);
$vals['biography_n'] = htmlspecialchars($obj->biography, ENT_QUOTES, 'UTF-8');

$vals['quotes_a'] = explode("\n", $obj->quotes);
foreach ($vals['quotes_a'] as &$val) {
    $val = trim($val);
}

$vals['website_n'] = $obj->website;
$vals['jabber_n'] = $obj->jabber;
$vals['telegram_n'] = $obj->telegram;
$vals['facebook_n'] = $obj->facebook;
$vals['twitter_n'] = $obj->twitter;
$vals['steam_n'] = $obj->steam;
$vals['skype_n'] = $obj->skype;
$vals['github_n'] = $obj->github;
$vals['userscript_n'] = $obj->userscript;
$vals['closedprofile_b'] = $user->hasClosedProfile($_SESSION['id']);
$vals['canshowwhitelist_b'] = $vals['closedprofile_b'];
$wl = $user->getWhitelist($_SESSION['id']);
$i = 0;
foreach ($wl as &$val) {
    $vals['whitelist_a'][$i++] = User::getUsername($val);
}

$vals['dateformat_n'] = $obj->dateformat;

$user->getTPL()->assign($vals);
$user->getTPL()->draw('preferences/profile');
