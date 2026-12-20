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
$guide = (string) file_get_contents("{$_SERVER['DOCUMENT_ROOT']}/tpl/{$user->getTemplate()}/langs/{$lang}/formatting.html");
// each <nerdz-example> of the guide: what to write, and next to it what it becomes, rendered
// by the site itself, so that the guide can't tell anything else than what the site does
$vals['formatting_n'] = preg_replace_callback(
    '#<nerdz-example>\n?(.*?)\n?</nerdz-example>#s',
    static fn ($m) => '<tr><td><pre>'.htmlspecialchars($m[1], ENT_QUOTES, 'UTF-8').'</pre></td><td>'.NERDZ\Core\Markdown::render($m[1]).'</td></tr>',
    // the images of the examples come from the site they are read on
    str_replace('https://www.nerdz.eu/static/', NERDZ\Core\System::getResourceDomain().'/static/', $guide)
);
$user->getTPL()->assign($vals);
$user->getTPL()->draw('base/formatting');
