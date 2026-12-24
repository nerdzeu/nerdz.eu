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
use NERDZ\Core\Pms;
use NERDZ\Core\Security;
use NERDZ\Core\User;
use NERDZ\Core\Utils;

// Votes the private message pmid: thumb is 1, -1, or 0 to take the vote back. It answers with the
// sum of the votes, as the votes of the posts do.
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

$pmid = $_POST['pmid'] ?? '';
$thumb = $_POST['thumb'] ?? '';
if (!is_string($pmid) || !preg_match('#^[1-9][0-9]*$#D', $pmid) || !in_array($thumb, ['-1', '0', '1'], true)) {
    die(Utils::JSONResponse('error', $user->lang('ERROR')));
}

$pms = new Pms();
if (!$pms->isMine((int) $pmid)) {
    die(Utils::JSONResponse('error', $user->lang('ERROR')));
}

$dbResponse = $pms->setThumbs($pmid, $thumb);
if ($dbResponse != Db::NO_ERRSTR) {
    die(Utils::jsonDbResponse($dbResponse));
}

die(Utils::JSONResponse('thumbs', $pms->getThumbs($pmid)));
