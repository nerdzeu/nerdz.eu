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
use NERDZ\Core\Project;
use NERDZ\Core\User;

$user = new User();
$project = new Project();
ob_start(\NERDZ\Core\Utils::minifyHTML(...));

$id = isset($_POST['id']) && is_numeric($_POST['id']) ? $_POST['id'] : false;

if (!$user->isLogged() || !$id || !($info = $project->getObject($id)) || $project->getOwner($id) != $_SESSION['id']) {
    die($user->lang('ERROR'));
}

$vals = [];

function sortbyusername($a, $b)
{
    return (strtolower($a) < strtolower($b)) ? -1 : 1;
}

$vals['photo_n'] = $info->photo;
$vals['website_n'] = $info->website;
$vals['name_n'] = $info->name;

$mem = $project->getMembers($info->counter);

$vals['members_n'] = count($mem);
$vals['members_a'] = [];

foreach ($mem as &$uid) {
    $uid = User::getUsername($uid);
}

$vals['members_a'] = $mem;

usort($vals['members_a'], sortbyusername(...));

$vals['id_n'] = $info->counter;

// Markdown, stored as written: the lines as they are (indentation means something), escaped
// for the textarea
$lines = static fn ($text) => array_map(
    static fn ($line) => htmlspecialchars(rtrim($line, "\r"), ENT_QUOTES, 'UTF-8'),
    explode("\n", (string) $text)
);
$vals['description_a'] = $lines($info->description);
$vals['goal_a'] = $lines($info->goal);

$vals['openproject_b'] = $project->isOpen($info->counter);
$vals['visibleproject_b'] = $info->visible;
$vals['privateproject_b'] = $info->private;

$user->getTPL()->assign($vals);
$user->getTPL()->draw('preferences/projects/manage');
