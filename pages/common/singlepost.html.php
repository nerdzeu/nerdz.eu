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

/**
 * Provided by the script that includes this file.
 *
 * @var \NERDZ\Core\User $user
 */
if (empty($hpid)) {
    die('$hpid required');
}

require_once $_SERVER['DOCUMENT_ROOT'].'/class/Autoload.class.php';
ob_start(\NERDZ\Core\Utils::minifyHTML(...));

use NERDZ\Core\Messages;

$prj = isset($prj);
$messages = new Messages();
// board.html.php?action=get renders any hpid it is sent
if (!$messages->canSeePost($hpid, $prj) || $messages->isFromBlacklisted($hpid, $prj)) {
    die($user->lang('ERROR'));
}
// a post of a list, drawn again after an edit, keeps the thumbnails; on its own page it is in full
$user->getTPL()->assign($messages->getPost($hpid, ['project' => $prj, 'truncate' => !empty($_POST['truncate'])]));

if (isset($draw)) {
    $user->getTPL()->draw(($prj ? 'project' : 'profile').'/post');
} else {
    return $user->getTPL()->draw(($prj ? 'project' : 'profile').'/post', true);
}
