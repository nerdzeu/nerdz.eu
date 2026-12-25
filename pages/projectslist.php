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

/**
 * Provided by the script that includes this file.
 *
 * @var \NERDZ\Core\User $user
 */

$validFields = ['name', 'description'];

$limit = isset($_GET['lim']) ? NERDZ\Core\Security::limitControl($_GET['lim'], 20) : 20;
$order = isset($_GET['desc']) && $_GET['desc'] == 1 ? 'DESC' : 'ASC';
$q = empty($_GET['q']) ? '' : htmlspecialchars($_GET['q'], ENT_QUOTES, 'UTF-8');
$orderby = isset($_GET['orderby']) ? NERDZ\Core\Security::fieldControl($_GET['orderby'], $validFields, 'name') : 'name';

$vals = [];

// the name is stored escaped, the description as written
$q = $orderby === 'description' && is_string($_GET['q'] ?? null) ? trim($_GET['q']) : $q;
$listed = \NERDZ\Core\Project::listed($user->isLogged() ? (int) $_SESSION['id'] : 0);
$query = empty($q)
    ? "SELECT name, description,counter
      FROM groups g WHERE {$listed}
      ORDER BY {$orderby} {$order} LIMIT {$limit}"
    : [
          "SELECT name,description, counter
           FROM groups g WHERE {$listed} AND CAST({$orderby} AS TEXT) ILIKE ?
           ORDER BY {$orderby} {$order} LIMIT {$limit}",
           [
               "%{$q}%",
           ],
      ];

$vals['list_a'] = [];

if (($r = Db::query($query, Db::FETCH_STMT))) {
    $i = 0;
    while (($o = $r->fetch(PDO::FETCH_OBJ))) {
        $vals['list_a'][$i]['id_n'] = $o->counter;
        $vals['list_a'][$i]['name_n'] = $o->name;
        $vals['list_a'][$i]['description_n'] = htmlspecialchars(\NERDZ\Core\Markdown::plain($o->description), ENT_QUOTES, 'UTF-8');
        $vals['list_a'][$i]['name4link_n'] = \NERDZ\Core\Utils::projectLink($o->name);
        ++$i;
    }
}

\NERDZ\Core\Security::setNextAndPrevURLs(
    $vals,
    $limit,
    [
        'order' => $order,
        'query' => $orderby === 'description' ? htmlspecialchars($q, ENT_QUOTES, 'UTF-8') : $q,
        'field' => empty($_GET['orderby']) ? '' : $_GET['orderby'],
        'validFields' => $validFields,
    ]
);

$user->getTPL()->assign($vals);
$user->getTPL()->draw('base/projectslist');
