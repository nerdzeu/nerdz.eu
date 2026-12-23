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

use NERDZ\Core\Mailing;
use NERDZ\Core\User;
use NERDZ\Core\Utils;

// Unsubscribes from the mailings the user of an unsubscribe link (Mailing): the page
// unsubscribe.php posts id and tok here, and the mail clients post "List-Unsubscribe=One-Click"
// to the URL of the List-Unsubscribe header (RFC 8058), that has them in its query. The token
// of the link is the proof: no login, no CSRF token needed.
$user = new User();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    die(Utils::JSONResponse('error', $user->lang('ERROR')));
}

$delivery = Mailing::findDelivery($_POST['id'] ?? $_GET['id'] ?? null, $_POST['tok'] ?? $_GET['tok'] ?? null);
if ($delivery === null) {
    http_response_code(404);
    die(Utils::JSONResponse('error', $user->lang('UNSUBSCRIBE_LINK_INVALID')));
}

if (!Mailing::subscribe((int) $delivery->user, false)) {
    http_response_code(500);
    die(Utils::JSONResponse('error', $user->lang('ERROR').': '.$user->lang('TRY_LATER')));
}

die(Utils::JSONResponse('ok', $user->lang('UNSUBSCRIBE_DONE')));
