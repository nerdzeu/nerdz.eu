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
$lang = $user->getLanguage();

$vals = [];
// terms and privacy policy are the same for every template: data/langs/<lang>/terms.html
$vals['terms_n'] = file_get_contents("{$_SERVER['DOCUMENT_ROOT']}/data/langs/{$lang}/terms.html");
$user->getTPL()->assign($vals);
$user->getTPL()->draw('base/terms');
