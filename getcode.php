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
use NERDZ\Core\Messages;
use NERDZ\Core\Db;

$user = new Messages();

$ncode = isset($_GET['ncode']) && is_numeric($_GET['ncode']) && intval($_GET['ncode']) > 0 ? (int) $_GET['ncode'] : 1;

if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $id = intval($_GET['id']);
} elseif (isset($_GET['gid']) && is_numeric($_GET['gid'])) {
    $gid = intval($_GET['gid']);
}

if (!isset($id) || !isset($gid)) {
    if (isset($_GET['pcid']) && is_numeric($_GET['pcid'])) {
        $pcid = intval($_GET['pcid']);
    }

    if (isset($_GET['gcid']) && is_numeric($_GET['gcid'])) {
        $gcid = intval($_GET['gcid']);
    }
}

if ((isset($id) || isset($gid)) && isset($_GET['pid']) && is_numeric($_GET['pid'])) {
    $pid = intval($_GET['pid']);
}

if ((isset($id) || isset($gid)) && isset($pid)) {
    $new = $id ?? $gid;
    if (!($o = Db::query(
        [
            'SELECT "hpid", "message" FROM "'.(isset($id) ? '' : 'groups_').'posts" WHERE "pid" = :pid AND "to" = :new',
                [
                    ':pid' => $pid,
                    ':new' => $new,
                ],
            ],
        Db::FETCH_OBJ
    )) || !$user->canSeePost($o->hpid, isset($gid)) || $user->isFromBlacklisted($o->hpid, isset($gid))) {
        die('Error');
    }
} elseif (isset($pcid) || isset($gcid)) {
    $new = $pcid ?? $gcid;
    if (!($o = Db::query(
        [
            'SELECT "message" FROM "'.(isset($pcid) ? '' : 'groups_').'comments" WHERE "hcid" = :hcid',
                [
                    ':hcid' => $new,
                ],
            ],
        Db::FETCH_OBJ
    )) || !$user->canSeeComment($new, !isset($pcid)) || $user->isFromBlacklisted($new, !isset($pcid), true)) {
        die('error');
    }
} else {
    die();
}
// the code blocks of the message, numbered from 1 as the page numbers them
$codes = NERDZ\Core\Markdown::codes((string) $o->message);
if (isset($codes[$ncode])) {
    // A feature: users host their userscripts and styles here, at a permanent URL. It makes
    // this origin serve user-written scripts: a Content-Security-Policy with script-src 'self'
    // would have to exclude this path.
    match (strtolower(trim($codes[$ncode]['lang']))) {
        'js', 'javascript', 'jquery' => header('Content-type: application/javascript; charset=utf-8'),
        'css' => header('Content-Type: text/css; charset=utf-8'),
        default => header('Content-Type: text/plain; charset=utf-8'),
    };
    header('X-Content-Type-Options: nosniff');
    die($codes[$ncode]['code']);
}
header('Content-Type: text/plain; charset=utf-8');
die('Wrong GET parameters');
