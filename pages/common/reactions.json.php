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
use NERDZ\Core\Reactions;
use NERDZ\Core\Security;
use NERDZ\Core\User;
use NERDZ\Core\Utils;

// The reactions to the posts, the comments and, with $pm, the private messages (N.reactions in jclass.js). action is
// - picker: the reactions the user can choose from (Reactions::picker);
// - add, remove: the reaction name, to the message id: a comment with comment set. It
//   answers with the new HTML of the reactions to the message (Reactions::bar).
$user = new User();

if (!Security::csrfRequestControl()) {
    die(Utils::JSONResponse('error', $user->lang('ERROR').': token'));
}

if (!Security::refererControl()) {
    die(Utils::JSONResponse('error', $user->lang('ERROR').': referer'));
}

if (!$user->isLogged()) {
    die(Utils::JSONResponse('error', $user->lang('REGISTER')));
}

if (!Reactions::enabled()) {
    die(Utils::JSONResponse('error', $user->lang('ERROR')));
}

$reactions = new Reactions($user);
$action = $_POST['action'] ?? '';

if ($action === 'picker') {
    die(Utils::JSONResponse('ok', $reactions->picker()));
}

$id = $_POST['id'] ?? '';
$name = $_POST['name'] ?? '';
if (!in_array($action, ['add', 'remove'], true) || !is_string($id) || !preg_match('#^[1-9][0-9]*$#D', $id) || !is_string($name)) {
    die(Utils::JSONResponse('error', $user->lang('ERROR')));
}

$kind = isset($pm) ? Reactions::PM : (empty($_POST['comment']) ? Reactions::POST : Reactions::COMMENT);
$project = isset($prj);
if (!Reactions::canSee((int) $id, $kind, $project)) {
    die(Utils::JSONResponse('error', $user->lang('ERROR')));
}

$dbResponse = $reactions->set((int) $id, $kind, $project, $name, $action === 'add');
if ($dbResponse != Db::NO_ERRSTR) {
    die(Utils::jsonDbResponse($dbResponse));
}

die(Utils::JSONResponse('ok', $reactions->bar((int) $id, $kind, $project)));
