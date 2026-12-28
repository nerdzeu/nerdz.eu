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

use NERDZ\Core\OAuth2Client;
use NERDZ\Core\Utils;

/**
 * The applications that use the API, of the owners who chose to show them (preferences).
 * Provided by the script that includes this file.
 *
 * @var \NERDZ\Core\User $user
 */
$vals = ['applications_a' => []];
foreach (OAuth2Client::listed() as $o) {
    $vals['applications_a'][] = [
        'name_n' => $o->name,
        'description_n' => OAuth2Client::describe($o->description),
        'official_b' => (bool) $o->official,
        'owner_n' => $o->username,
        'owner4link_n' => Utils::userLink($o->username),
        'scope_n' => str_replace(' ', ', ', (string) $o->scope),
    ];
}

$user->getTPL()->assign($vals);
$user->getTPL()->draw('base/applications');
