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

namespace NERDZ\Core;

error_reporting(E_ALL);

class Config
{
    private static $instance;

    private function __construct()
    {
        $config = file_get_contents($_SERVER["DOCUMENT_ROOT"]."/config.json");

        if (!$config) {
            throw new \RuntimeException("Can't find config.json in server document root.");
        }
        $config = json_decode($config);

        $CONSTANTS = [
            'MIN_LENGTH_USER' => 2,
            'MIN_LENGTH_PASS' => 6,
            'MIN_LENGTH_NAME' => 2,
            'MIN_LENGTH_SURNAME' => 2,
            'CAPTCHA_LEVEL' => 5,

            'CAMO_KEY' => '',
            // the key of the "remember me" cookies (User::autoLoginToken); empty: md5 of the hash
            'AUTOLOGIN_KEY' => '',
            // the key before the last change of AUTOLOGIN_KEY, and until when (a date, like
            // 2027-01-22: the 30 days of a cookie) its cookies still log in, made again with the
            // new key: a new key logs nobody out. Empty: only AUTOLOGIN_KEY
            'AUTOLOGIN_KEY_PREVIOUS' => '',
            'AUTOLOGIN_KEY_PREVIOUS_UNTIL' => '',
            'MEDIA_HOST' => '',
            'STATIC_HOST' => '',

            'POSTGRESQL_HOST' => -1,
            'POSTGRESQL_DATA_NAME' => -1,
            'POSTGRESQL_USER' => -1,
            'POSTGRESQL_PASS' => -1,
            'POSTGRESQL_PORT' => -1,
            'SITE_HOST' => -1,
            'SITE_NAME' => -1,
            'MOBILE_HOST' => -1,
            'ISSUE_GIT_KEY' => '',
            // Amazon SES (Mailer): an empty sender address logs the emails instead of sending them
            'SES_FROM_ADDRESS' => '',
            'SES_REGION' => 'eu-central-1',
            // empty: the AWS SDK looks for the credentials itself (environment, ~/.aws, instance role)
            'AWS_ACCESS_KEY_ID' => '',
            'AWS_SECRET_ACCESS_KEY' => '',
            // the announcements of tools/mailing.php: their own sender and region of SES (whose
            // reputation, quota and sandbox are their own), so that their bounces can't stop
            // the emails of the site. Empty: SES_FROM_ADDRESS and SES_REGION
            'SES_MAILING_FROM_ADDRESS' => '',
            'SES_MAILING_REGION' => '',
            'TRUSTED_PROXIES' => [],
            'API_URL' => '',
            // the OAuth2 client of the website's own tokens for the live notifications of the API
            // (OAuth2::streamToken): 0 keeps the notifications on polling
            'STREAM_CLIENT_ID' => 0,
            // where the media host (nerdzeu/nerdz-media) serves the files, like https://i.nerdz.eu:
            // its images are shown as they are (no camo), its videos are played. Empty: no media
            // (the uploads need API_URL and STREAM_CLIENT_ID too, for the token: OAuth2::mediaToken)
            'MEDIA_URL' => '',
            // https in production; http only for a local development stack
            'SITE_SCHEME' => 'https',
            // the project (its id) where tools/announce.php posts the new versions of CHANGELOG.md
            // after a deploy, and the user (an owner or member) who writes them; 0 or '': none
            'ANNOUNCE_PROJECT' => 0,
            'ANNOUNCE_USER' => '',
        ];

        // settings of features that no longer exist: ignored, so that an old config.json still works
        $RETIRED = ['SMTP_SERVER', 'SMTP_PORT', 'SMTP_USER', 'SMTP_PASS'];

        foreach ($config as $const_key => $const_val) {
            if (in_array($const_key, $RETIRED, true)) {
                continue;
            }
            if (!isset($CONSTANTS[$const_key])) {
                throw new \RuntimeException('Unknown constant: '.$const_key);
            }

            self::add($const_key, $const_val);
            unset($CONSTANTS[$const_key]);
        }

        // second (and last) iteration
        foreach ($CONSTANTS as $rkey => $rval) {
            if ($rval === -1) {
                throw new \RuntimeException('Missing constant from your config: '.$rkey);
            }

            self::add($rkey, $rval);
        }
    }

    public static function init()
    {
        if (empty(self::$instance)) {
            self::$instance = new self();
        }
    }

    public static function add($key, $value)
    {
        define(__NAMESPACE__.'\\Config\\'.$key, $value);
    }
}
