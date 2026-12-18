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
use NERDZ\Core\PasswordReset;

/**
 * Provided by the script that includes this file.
 *
 * @var \NERDZ\Core\User $user
 */

if ($user->isLogged()) {
    header('Location: /home.php');
    exit;
}

if (!isset($_GET['tok'], $_GET['id'])) {
    // the form that asks for the link
    $user->getTPL()->draw('base/reset');
} elseif (($account = PasswordReset::find($_GET['id'], $_GET['tok'])) === null) {
    // a link that doesn't work (any more): the form to ask for a new one, saying why
    $user->getTPL()->draw('base/reset');
    $why = json_encode($user->langText('RESET_LINK_EXPIRED'), JSON_HEX_TAG | JSON_HEX_AMP);
    echo "<script>document.getElementById('error').textContent = {$why};</script>";
} else {
    // the form for the new password
    $user->getTPL()->assign([
        'username_n' => $account->username,
        'resettoken_n' => $_GET['tok'],
        'resetkey_n' => (int) $_GET['id'],
    ]);
    $user->getTPL()->draw('base/reset-token');
}
