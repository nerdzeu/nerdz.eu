<?php

/*
Copyright (C) 2010-2026 Paolo Galeone <nessuno@nerdz.eu>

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

use NERDZ\Core\Reactions;
use NERDZ\Core\Security;
use NERDZ\Core\User;
use NERDZ\Core\Utils;
use NERDZ\Core\Votes;

// Who voted the post id, or the comment id with comment set (N.votes in jclass.js), with the
// strings of the dialog: a page at a time, the next one with after, the next of the page before.
// Who can read the message can see its votes.
$user = new User();

if (!Security::refererControl()) {
    die(Utils::JSONResponse('error', $user->lang('ERROR').': referer'));
}

$id = $_POST['id'] ?? '';
$comment = !empty($_POST['comment']);
$project = isset($prj);
if (!is_string($id) || !preg_match('#^[1-9][0-9]{0,17}$#D', $id)
    || !Reactions::canSee((int) $id, $comment ? Reactions::COMMENT : Reactions::POST, $project)) {
    die(Utils::JSONResponse('error', $user->lang('ERROR')));
}

$after = $_POST['after'] ?? '';
$page = Votes::page((int) $id, $comment, $project, is_string($after) ? $after : '');
if ($after !== '') {
    die(Utils::JSONResponse('ok', $page));
}

die(Utils::JSONResponse('ok', $page + [
    'count' => Votes::count((int) $id, $comment, $project),
    'title' => $user->langText('VOTES_WHO'),
    'none' => $user->langText('VOTES_NONE'),
    'close' => $user->langText('CLOSE'),
]));
