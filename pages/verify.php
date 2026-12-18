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
use NERDZ\Core\EmailVerification;

/**
 * Provided by the script that includes this file.
 *
 * @var \NERDZ\Core\User $user
 */

// Opening the link only shows what it confirms: the confirmation is a POST (verify.json.php),
// so that the mail scanners that open the links of an email confirm nothing.
$link = EmailVerification::find($_GET['id'] ?? null, $_GET['tok'] ?? null);

if ($link === null) {
    $vals = [
        'verifydescr_n' => $user->lang('VERIFY_LINK_EXPIRED'),
        'verifyid_n' => 0,
        'verifytoken_n' => '',
    ];
} else {
    // username and email are stored escaped for HTML; lang() escapes the rest
    $descr = $link->kind === EmailVerification::KIND_REGISTER ? 'VERIFY_REGISTER_DESCR' : 'VERIFY_CHANGE_DESCR';
    $vals = [
        'verifydescr_n' => strtr($user->lang($descr), ['{email}' => $link->email, '{username}' => $link->username]),
        'verifyid_n' => $link->id,
        'verifytoken_n' => $_GET['tok'],
    ];
}

$user->getTPL()->assign($vals);
$user->getTPL()->draw('base/verify');
