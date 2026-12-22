<?php

/*
Copyright (C) 2026 Paolo Galeone <nessuno@nerdz.eu>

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
use NERDZ\Core\Media;
use NERDZ\Core\OAuth2;
use NERDZ\Core\Security;
use NERDZ\Core\User;
use NERDZ\Core\Utils;

// The address of the media host (api.nerdz.eu/v1/media) and a token of the logged user that can
// only upload, list and delete their own media (scope media:write): {url, token, expires_in}.
// The page sends it in Authorization: Bearer, and asks again shortly before expires_in. The
// message is 'disabled' when the website's tokens are not configured, 'logged_out' when the
// session ended while the page was open.
$user = new User();

if (!$user->isLogged()) {
    die(Utils::JSONResponse('error', 'logged_out'));
}

if (!Security::refererControl()) {
    die(Utils::JSONResponse('error', $user->lang('ERROR').': referer'));
}

$media = OAuth2::mediaToken();
if ($media === null) {
    die(Utils::JSONResponse('error', 'disabled'));
}

// the limits of the media host: the page refuses a larger file before sending it
die(Utils::JSONResponse('ok', $media + ['max_image_mb' => Media::MAX_IMAGE_MB, 'max_video_mb' => Media::MAX_VIDEO_MB]));
