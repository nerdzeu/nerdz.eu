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
use NERDZ\Core\User;

ob_start(array('NERDZ\\Core\\Utils', 'minifyHTML'));

$user = new User();
$notification = new Notification(); // group notification by default

if ($user->isLogged()) {
    $vals = [];
    if (isset($_POST['keepUnread'])) {
        // the unread notifications stay unread until opened (notifyRead.json.php), above the read ones
        $unread = $notification->show('all', false);
        foreach ($unread as &$n) {
            $n['unread_b'] = true;
        }
        unset($n);
        $story = $notification->story();
        foreach ($story as &$n) {
            $n['unread_b'] = false;
        }
        unset($n);
        $vals['list_a'] = array_merge($unread, $story);
        $vals['unread_n'] = count($unread);
    } else {
        $vals['list_a'] = $notification->show('all', !isset($_POST['doNotDelete']));

        if (!count($vals['list_a'])) {
            $vals['list_a'] = $notification->story();
        } elseif (!isset($_POST['doNotDelete'])) {
            // only what has just been read belongs to the history
            $notification->updateStory($vals['list_a']);
        }
    }

    $user->getTPL()->assign($vals);
    $user->getTPL()->draw('profile/notify');
} else {
    echo $user->lang('REGISTER');
}
