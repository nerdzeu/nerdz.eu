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
use NERDZ\Core\OAuth2;
use NERDZ\Core\Security;
use NERDZ\Core\User;
use NERDZ\Core\Utils;

// The address of the API's websocket of live notifications and a token that can only read
// them: {url, token, expires_in}. The page offers the token as a subprotocol of the websocket,
// not in the URL, that ends up in the logs. On error the page keeps polling the counters; it
// stops asking for the stream when the message is 'disabled' (not configured) or 'logged_out'
// (the session ended while the page was open).
$user = new User();

if (!$user->isLogged()) {
    die(Utils::JSONResponse('error', 'logged_out'));
}

if (!Security::refererControl()) {
    die(Utils::JSONResponse('error', $user->lang('ERROR').': referer'));
}

$stream = OAuth2::streamToken();
if ($stream === null) {
    die(Utils::JSONResponse('error', 'disabled'));
}

die(Utils::JSONResponse('ok', $stream));
