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
use NERDZ\Core\Db;
use NERDZ\Core\Pager;
use NERDZ\Core\User;

/**
 * Provided by the script that includes this file.
 *
 * @var \NERDZ\Core\User $user
 */

// show: everybody (''), the ones online, or the ones the user follows
$shows = [
    '' => 'TRUE',
    'online' => User::ONLINE_SQL,
];
if ($user->isLogged()) {
    $shows['following'] = 'counter IN (SELECT "to" FROM followers WHERE "from" = '.(int) $_SESSION['id'].')';
}
// who appears offline is after the others, not where the last visit would tell it
$sorts = [
    '' => 'LOWER(username), counter',
    'active' => 'CASE WHEN viewonline THEN last END DESC NULLS LAST, counter DESC',
    'newest' => 'registration_time DESC, counter DESC',
];
$param = static fn (string $name): string => is_string($_GET[$name] ?? null) ? trim($_GET[$name]) : '';
$show = isset($shows[$param('show')]) ? $param('show') : '';
$sort = isset($sorts[$param('sort')]) ? $param('sort') : '';
$q = $param('q');

$where = 'TRUE';
$bind = [];
if ($q !== '') {
    // the names are escaped in the database
    $where = "(username ILIKE :q OR name || ' ' || surname ILIKE :q)";
    $bind[':q'] = '%'.addcslashes(htmlspecialchars($q, ENT_QUOTES, 'UTF-8'), '\\%_').'%';
}

// how many users each choice shows
$counts = [];
foreach ($shows as $name => $condition) {
    $o = Db::query(["SELECT COUNT(*) AS cc FROM users WHERE {$where} AND {$condition}", $bind], Db::FETCH_OBJ);
    $counts[$name] = $o ? (int) $o->cc : 0;
}

$pager = new Pager($counts[$show]);
$stmt = Db::query(["SELECT counter FROM users WHERE {$where} AND {$shows[$show]} ORDER BY {$sorts[$sort]}".$pager->sql(), $bind], Db::FETCH_STMT);
$users = $stmt ? $stmt->fetchAll(PDO::FETCH_COLUMN) : [];

$params = ['show' => $show, 'sort' => $sort, 'q' => $q];
$choices = static fn (string $what, array $labels): array => array_map(
    static fn (string $name, string $label): array => [
        'name_n' => $label,
        'url_n' => Pager::url([$what => $name] + $params),
        'active_b' => $params[$what] === $name,
    ],
    array_keys($labels),
    $labels
);
$labels = ['' => 'EVERYBODY', 'online' => 'ONLINE', 'following' => 'YOU_FOLLOW'];

$user->getTPL()->assign([
    'type_n' => 'list',
    'list_a' => array_map($user->getBasicInfo(...), $users),
    'shows_a' => $choices('show', array_map(
        static fn (string $name): string => $user->lang($labels[$name]).' ('.$counts[$name].')',
        array_combine(array_keys($shows), array_keys($shows))
    )),
    'sorts_a' => $choices('sort', [
        '' => $user->lang('USERNAME'),
        'active' => $user->lang('LAST_VISIT'),
        'newest' => $user->lang('NEWEST'),
    ]),
    'show_n' => $show,
    'sort_n' => $sort,
    'q_n' => htmlspecialchars($q, ENT_QUOTES, 'UTF-8'),
    'displayedusers_n' => count($users),
    'totalusers_n' => $counts[$show],
] + $pager->vals($params));
$user->getTPL()->draw('base/userslist');
