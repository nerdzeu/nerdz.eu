<?php

/*
 * PHPStan bootstrap: declares the constants that NERDZ\Core\Config and
 * NERDZ\Core\Db define at runtime with define(), so static analysis knows
 * they exist and what type they have. Never loaded by the application.
 */

namespace NERDZ\Core\Config;

const MIN_LENGTH_USER = 2;
const MIN_LENGTH_PASS = 6;
const MIN_LENGTH_NAME = 2;
const MIN_LENGTH_SURNAME = 2;
const CAPTCHA_LEVEL = 5;
const CAMO_KEY = '';
const AUTOLOGIN_KEY = '';
const AUTOLOGIN_KEY_PREVIOUS = '';
const AUTOLOGIN_KEY_PREVIOUS_UNTIL = '';
const ANNOUNCE_PROJECT = 0;
const ANNOUNCE_USER = '';
const MEDIA_HOST = '';
const STATIC_HOST = '';
const POSTGRESQL_HOST = '';
const POSTGRESQL_DATA_NAME = '';
const POSTGRESQL_USER = '';
const POSTGRESQL_PASS = '';
const POSTGRESQL_PORT = '';
const SITE_HOST = '';
const SITE_NAME = '';
const MOBILE_HOST = '';
const ISSUE_GIT_KEY = '';
const SES_FROM_ADDRESS = '';
const SES_REGION = 'eu-central-1';
const SES_MAILING_FROM_ADDRESS = '';
const SES_MAILING_REGION = '';
const AWS_ACCESS_KEY_ID = '';
const AWS_SECRET_ACCESS_KEY = '';
const TRUSTED_PROXIES = [];
const API_URL = '';
const STREAM_CLIENT_ID = 0;
const MEDIA_URL = '';
const SITE_SCHEME = 'https';
const USERS_NEWS = 0;
const DELETED_USERS = 0;
const ISSUE_BOARD = 0;
const PROJECTS_NEWS = 0;
