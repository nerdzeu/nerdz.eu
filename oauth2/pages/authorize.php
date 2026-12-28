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
use NERDZ\Core\Db;
use NERDZ\Core\OAuth2;
use NERDZ\Core\Config;
use NERDZ\Core\User;
use NERDZ\Core\Utils;

/**
 * Provided by the script that includes this file.
 *
 * @var \NERDZ\Core\User $user
 */

$client_id = isset($_GET['client_id']) && is_numeric($_GET['client_id']) ? trim($_GET['client_id']) : false;
$redirect_uri = isset($_GET['redirect_uri']) ? trim($_GET['redirect_uri']) : false;
$response_type = isset($_GET['response_type']) ? trim($_GET['response_type']) : false;
$scopes = isset($_GET['scope']) ? trim($_GET['scope']) : false;
$state = isset($_GET['state']) ? trim($_GET['state']) : '';
// PKCE (RFC 7636): forwarded to the API, that binds the authorization code to the challenge
$code_challenge = isset($_GET['code_challenge']) ? trim($_GET['code_challenge']) : '';
$code_challenge_method = isset($_GET['code_challenge_method']) ? trim($_GET['code_challenge_method']) : '';

if (!$client_id || !$redirect_uri || !$response_type || !$scopes) {
    $vals['error_n'] = "{$user->lang('MISSING')}: client_id, redirect_uri, response_type, scopes";
} else {
    $vals = [];
    $client = Db::query(
        [
            'SELECT name, redirect_uri, description, official FROM oauth2_clients WHERE id = :id',
            [
                ':id' => $client_id,
            ],
        ],
        Db::FETCH_OBJ
    );

    if (!$client) {
        $vals['error_n'] = "{$user->lang('ERROR')}: client not found";
    } else {
        $vals['scopes_a'] = array_map($user->lang(...), OAuth2::getScopes($scopes));
        if (empty($vals['scopes_a'])) {
            $vals['error_n'] = "{$user->lang('MISSING')}: valid scopes";
        } else {
            if ($client->redirect_uri !== $redirect_uri) {
                $vals['error_n'] = 'redirect_uri: mismatch';
            } elseif (!Utils::isValidRedirectURI($redirect_uri)) {
                // a client inserted in the database by hand: the cancel link must not run code
                $vals['error_n'] = 'redirect_uri: invalid';
            } else {
                $vals['client_n'] = $client->name;
                $vals['official_b'] = (bool) $client->official;
                $vals['description_n'] = $client->description;
                $vals['authorizeurl_n'] = Config\API_URL.'/v1/oauth2/authorize';
                $vals['responsetype_n'] = htmlspecialchars($_GET['response_type'], ENT_QUOTES, 'UTF-8');
                $vals['clientid_n'] = $client_id;
                $vals['redirecturi_n'] = htmlspecialchars($_GET['redirect_uri'], ENT_QUOTES, 'UTF-8');
                $vals['scope_n'] = htmlspecialchars($_GET['scope'], ENT_QUOTES, 'UTF-8');
                $vals['state_n'] = htmlspecialchars($state, ENT_QUOTES, 'UTF-8');
                $vals['codechallenge_n'] = htmlspecialchars($code_challenge, ENT_QUOTES, 'UTF-8');
                $vals['codechallengemethod_n'] = htmlspecialchars($code_challenge_method, ENT_QUOTES, 'UTF-8');
                // denying sends the user back to the client with the error defined by RFC 6749
                $deny = ['error' => 'access_denied'];
                if ($state !== '') {
                    $deny['state'] = $state;
                }
                $vals['denyurl_n'] = htmlspecialchars(
                    $redirect_uri.(!str_contains($redirect_uri, '?') ? '?' : '&').http_build_query($deny),
                    ENT_QUOTES,
                    'UTF-8'
                );
                $vals['authorized_n'] = $_SESSION['id'];
                // signs what the form sends: the API checks the code against these parameters
                $vals['authorizedcode_n'] = User::authorizedCode($_SESSION['id'], (string) $client_id, $_GET['redirect_uri'], $_GET['scope']);
            }
        }
    }
}
$user->getTPL()->assign($vals);
$user->getTPL()->draw('oauth2/authorize');
