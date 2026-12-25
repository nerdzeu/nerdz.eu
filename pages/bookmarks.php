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
use NERDZ\Core\Pager;
use NERDZ\Core\Project;
use NERDZ\Core\Utils;
use NERDZ\Core\Messages;

/**
 * Provided by the script that includes this file.
 *
 * @var \NERDZ\Core\User $user
 */

$messages = new Messages();

$order = isset($_GET['asc']) && $_GET['asc'] == 1 ? 'ASC' : 'DESC';
$q = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$prj = isset($_GET['project']);

if ($prj) {
    $from = 'groups_bookmarks b INNER JOIN groups_posts p ON p.hpid = b.hpid INNER JOIN groups g ON g.counter = p."to"';
    $linkMethod = 'projectLink';
    $nameMethod = 'getName';
    $object = new Project();
} else {
    $from = 'bookmarks b INNER JOIN posts p ON p.hpid = b.hpid';
    $linkMethod = 'userLink';
    $nameMethod = 'getUsername';
    $object = $user;
}

$where = 'b."from" = :id';
$bind = [':id' => $_SESSION['id']];
if ($prj) {
    // the posts of a project that became invisible, or that the user left
    $where .= ' AND '.Project::listed((int) $_SESSION['id']);
}
if ($q !== '') {
    // the messages are stored as written
    $where .= ' AND p.message ILIKE :q';
    $bind[':q'] = '%'.addcslashes($q, '\\%_').'%';
}

$count = Db::query(["SELECT COUNT(*) AS cc FROM {$from} WHERE {$where}", $bind], Db::FETCH_OBJ);
$pager = new Pager($count ? (int) $count->cc : 0);
$query = ["SELECT p.*, EXTRACT(EPOCH FROM b.time) AS time FROM {$from} WHERE {$where} ORDER BY b.time {$order}, b.hpid {$order}".$pager->sql(), $bind];

$vals = $pager->vals(['project' => $prj ? '1' : '', 'asc' => $order === 'ASC' ? '1' : '', 'q' => $q]);
$vals['project_b'] = $prj;
$vals['list_a'] = [];

if (($r = Db::query($query, Db::FETCH_STMT))) {
    $i = 0;
    while (($o = $r->fetch(PDO::FETCH_OBJ))) {
        $vals['list_a'][$i] = $messages->getPost(
            $o,
            [
                'project' => $prj,
                'truncate' => true,
            ]
        );

        $vals['list_a'][$i]['name_n'] = $object->$nameMethod($o->to);
        $vals['list_a'][$i]['preview_n'] = $messages->render(mb_strimwidth($o->message, 0, 256, '…', 'UTF-8'), true);
        $vals['list_a'][$i]['link_n'] = '/'.Utils::$linkMethod($vals['list_a'][$i]['name_n']).$o->pid;
        ++$i;
    }
}

$user->getTPL()->assign($vals);
$user->getTPL()->draw('profile/bookmarks');
