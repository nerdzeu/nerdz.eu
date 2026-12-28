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

use NERDZ\Core\User;
use NERDZ\Core\Captcha;
use NERDZ\Core\Db;
use NERDZ\Core\Utils;
use NERDZ\Core\OAuth2Client;

$user = new User();

if (!$user->isLogged()) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('REGISTER')));
}

$id = $_POST['id'] = isset($_POST['id']) && is_numeric($_POST['id']) ? trim($_POST['id']) : false;

if (!NERDZ\Core\Security::csrfControl($_POST['tok'] ?? 0)) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR').': token'));
}

$client = new OAuth2Client($id);
$info = $client->getObject();

if (!$info || $info->user_id != $_SESSION['id']) {
    die($user->lang('ERROR'));
}

// a new secret in place of the one of a confidential client, shown only here: the database keeps its
// hash. The old one stops working at once.
if (strtolower((string) ($_GET['action'] ?? '')) === 'secret') {
    $secret = $info->secret === '' ? null : $client->renewSecret();
    if ($secret === null) {
        die(Utils::JSONResponse('error', $user->lang('ERROR')));
    }
    die(Utils::JSONResponse('ok', ['id' => $info->id, 'secret' => $secret]));
}

// deleted for good, once its owner writes its name: who uses it is disconnected
if (strtolower((string) ($_GET['action'] ?? '')) === 'delete') {
    if (!OAuth2Client::isDeletable($info)) {
        die(Utils::JSONResponse('error', $user->lang('ERROR')));
    }
    $confirm = $_POST['confirm'] ?? '';
    if (!is_string($confirm) || !OAuth2Client::isNameOf($info, $confirm)) {
        die(Utils::JSONResponse('error', $user->lang('ERROR').': '.$user->lang('APPS_DELETE_NAME')));
    }
    if (!$client->delete((int) $_SESSION['id'])) {
        die(Utils::JSONResponse('error', $user->lang('ERROR')));
    }
    die(Utils::JSONResponse('ok', $user->lang('DELETED')));
}

$appData = [];
$appData["id"] = $id;

$redirectURI = isset($_POST['redirect_uri']) && is_string($_POST['redirect_uri']) ? trim($_POST['redirect_uri']) : '';
if (!Utils::isValidRedirectURI($redirectURI)) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR').': invalid redirect uri'));
}

if (empty($_POST["description"])) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR').': description'));
}

$appData["description"] = trim($_POST['description']);

foreach ($appData as &$value) {
    $value = htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

//htmlspecialchars empty return values FIX
if (count(array_filter($appData)) != count($appData)) {
    die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR').': INVALID UTF-8'));
}

// stored as it is, not HTML-escaped: see pages/application/create.json.php
$appData["redirect_uri"] = $redirectURI;


switch (isset($_GET['action']) ? strtolower($_GET['action']) : '') {

    case 'update':
        if (Db::NO_ERRNO != Db::query(
            [
                'UPDATE "oauth2_clients" SET "description" = :desc, "redirect_uri" = :redirect_uri, "listed" = :listed WHERE "id" = :id',
                [

                    ':desc' => $appData['description'],
                    ':redirect_uri' => $appData['redirect_uri'],
                    // in the public list (/applications.php): a checkbox, not sent when it is off
                    ':listed' => isset($_POST['listed']) ? 'true' : 'false',
                    ':id' => $id,
                ],
            ],
            Db::FETCH_ERRNO
        )
        ) {
            die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR')));
        }
        break;
    default:
        die(NERDZ\Core\Utils::JSONResponse('error', $user->lang('ERROR')));
}
die(NERDZ\Core\Utils::JSONResponse('ok', 'OK'));
