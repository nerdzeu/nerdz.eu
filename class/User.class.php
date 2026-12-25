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

use PDO;

require_once __DIR__.'/Autoload.class.php';

if (isset($_GET['id']) && !is_numeric($_GET['id']) && !is_array($_GET['id'])) {
    $_GET['id'] = new User()->getId(trim($_GET['id']));
}

class User
{
    /** How long a user is online after the last time they were seen (users.last): the API has the same. */
    public const int ONLINE_SECONDS = 120;

    /** The condition of the users that are online: the ones that chose to appear offline are not. */
    public const string ONLINE_SQL = '("viewonline" AND "last" > NOW() - INTERVAL \''.self::ONLINE_SECONDS.' SECONDS\')';

    private const string PRESENCE_SQL = self::ONLINE_SQL.' AS "online",
        "last_mobile" > NOW() - INTERVAL \''.self::ONLINE_SECONDS.' SECONDS\' AS "mobile",
        "last_desktop" > NOW() - INTERVAL \''.self::ONLINE_SECONDS.' SECONDS\' AS "desktop"';

    private $tpl;
    private $lang;
    private $tpl_no;
    private $templateConfig;
    private $browser;

    public function __construct()
    {
        $this->browser = new Browser($_SERVER['HTTP_USER_AGENT'] ?? '');

        if ($this->isFromMobileDevice() && !static::isOnMobileHost()) {
            header('Location: '.System::getScheme().'://'.Config\MOBILE_HOST.($_SERVER['REQUEST_URI'] ?? ''));
            exit;
        }

        $this->autoLogin(); //set template value on autologin (according to mobile or destktop version)
        $this->lang = $this->getBoardLanguage();

        // The templates decide whether a post is from today with date(), which uses
        // the default timezone: it must be the user's, the one getDate() uses, or
        // a post from after the user's midnight but before the server's shows "Today"
        // with no time.
        try {
            date_default_timezone_set(new \DateTimeZone($this->getTimezone())->getName());
        } catch (\Exception $e) {
            date_default_timezone_set('UTC');
        }

        $this->tpl = new RainTPL();
        $this->tpl->configure('tpl_dir', "{$_SERVER['DOCUMENT_ROOT']}/tpl/{$_SESSION['template']}/");
        // what production runs (version_n, commit_n, ...), on every page: the side menus show it
        // too, where an infinite scroll keeps the footer out of reach
        $this->tpl->assign(Changelog::templateValues());

        $this->tpl_no = $this->tpl->getActualTemplateNumber();
        $this->templateConfig = new TemplateConfig($this);

        if ($this->isLogged() && (($motivation = $this->checkSession()))) {
            require_once $_SERVER['DOCUMENT_ROOT'].'/data/bannedUser.php';
            die();
        }
    }

    public function getTemplateVariables()
    {
        if (!$this->isLogged()) {
            return false;
        }

        $tpl = $this->getTemplate();
        $row = Db::query(
            [
                'SELECT template_variables->CAST(:tpl AS text) as variables FROM profiles WHERE counter = :id',
                [
                    ':tpl' => (string) $tpl,
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_OBJ
        );

        return !$row || $row->variables == '' ? '{}' : $row->variables;
    }

    public function setTemplateVariables(array $obj)
    {
        if (!$this->isLogged()) {
            return false;
        }

        $row = Db::query(
            [
                'SELECT template_variables as o FROM profiles WHERE counter = :id',
                [
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_OBJ
        );
        if (!$row) {
            return false;
        }

        $fullVariables = json_decode($row->o);

        $field = $this->getTemplate();
        $fullVariables->$field = $obj;

        return Db::query(
            [
                'UPDATE profiles SET template_variables = :variables WHERE counter = :id',
                [
                    ':id' => $_SESSION['id'],
                    ':variables' => json_encode($fullVariables, JSON_FORCE_OBJECT),
                ],
            ],
            Db::FETCH_ERRNO
        );
    }

    public function getTemplateCfg()
    {
        return $this->templateConfig;
    }

    public function lang($index)
    {
        return nl2br(htmlspecialchars($this->langText($index), ENT_QUOTES, 'UTF-8'));
    }

    /**
     * The string $index of the user's language as the language file has it, neither escaped
     * for HTML nor with <br />: for plain text, such as the body of an email.
     */
    public function langText(string $index): string
    {
        $text = $this->strings()[$index] ?? null;
        if ($text === null) {
            // a missing string is a bug, but not one to answer with a fatal error
            System::dumpError("Missing language string {$index} ({$this->lang})");

            return $index;
        }

        return $text;
    }

    /** Whether the language files have the string $index. */
    public function hasLang(string $index): bool
    {
        return isset($this->strings()[$index]);
    }

    /** @return array<string, string> the strings of the user's language and template */
    private function strings(): array
    {
        $file = $_SERVER['DOCUMENT_ROOT']."/data/langs/{$this->lang}/default.json";
        $tplFile = $_SERVER['DOCUMENT_ROOT']."/tpl/{$this->tpl_no}/langs/{$this->lang}/json/default.json";
        // the modification times are in the key: a deploy that changes a language file is
        // seen at once, instead of serving the old strings (without the new keys) for an hour
        $cache = "language-file-{$this->lang}-{$this->tpl_no}-".@filemtime($file).'-'.@filemtime($tplFile).Config\SITE_HOST;
        if (!($_LANG = Utils::apcu_get($cache))) {
            $_LANG = Utils::apcu_set($cache, function () use ($file, $tplFile) {
                // first load default language file
                $defaultLang = json_decode(file_get_contents($file), true);

                // then we add eventually merge template additions
                if (is_readable($tplFile)) {
                    $defaultLang = array_merge($defaultLang, json_decode(file_get_contents($tplFile), true));
                }

                return $defaultLang;
            }, 3600);
        }

        return is_array($_LANG) ? $_LANG : [];
    }

    public function isFromMobileDevice()
    {
        return $this->browser->isMobile();
    }

    /** 'mobile' or 'desktop': the page says it to the API's stream and to online.json.php (N.device). */
    public function getDevice(): string
    {
        return $this->browser->getDevice();
    }

    public static function isOnMobileHost()
    {
        return isset($_SERVER['HTTP_HOST']) && $_SERVER['HTTP_HOST'] === Config\MOBILE_HOST;
    }

    public static function comeFromMobileHost()
    {
        return isset($_SERVER['HTTP_REFERER']) && parse_url($_SERVER['HTTP_REFERER'], PHP_URL_HOST) === Config\MOBILE_HOST;
    }

    public function getTPL()
    {
        return $this->tpl;
    }

    public function logout()
    {
        if ($this->isLogged()) {
            foreach (['nerdz_id', 'nerdz_u'] as $name) {
                if (isset($_COOKIE[$name])) {
                    setcookie($name, '', System::cookieOptions(time() - 3600));
                    unset($_COOKIE[$name]);
                }
            }
            WebPush::unsubscribeSession();
            OAuth2::revokeStreamToken();
            session_destroy();
        }
    }

    /**
     * The value of the "remember me" cookie (nerdz_u) of account $id, whose password hash is
     * $hash: it changes with the password. Keyed with AUTOLOGIN_KEY, so that the hashes alone
     * (a dump of the database) don't make one; without the key, the old value, md5($hash).
     */
    public static function autoLoginToken(int $id, string $hash, ?string $key = null): string
    {
        $key ??= Config\AUTOLOGIN_KEY;

        return $key === '' ? md5($hash) : hash_hmac('sha256', "{$id}:{$hash}", $key);
    }

    /**
     * Whether $cookie is the "remember me" cookie of account $id. Until LEGACY_AUTOLOGIN_UNTIL
     * the cookies made before AUTOLOGIN_KEY (md5 of the hash) work too, and are replaced:
     * nobody is logged out by the change. So do, until $previousUntil, the cookies of the key
     * $previous that AUTOLOGIN_KEY replaced (AUTOLOGIN_KEY_PREVIOUS, AUTOLOGIN_KEY_PREVIOUS_UNTIL).
     */
    public static function isAutoLoginToken(
        string $cookie,
        int $id,
        string $hash,
        ?string $key = null,
        ?int $now = null,
        ?string $previous = null,
        ?string $previousUntil = null,
    ): bool {
        $key ??= Config\AUTOLOGIN_KEY;
        if (hash_equals(static::autoLoginToken($id, $hash, $key), $cookie)) {
            return true;
        }

        $previous ??= Config\AUTOLOGIN_KEY_PREVIOUS;
        $previousUntil ??= Config\AUTOLOGIN_KEY_PREVIOUS_UNTIL;
        $until = $previousUntil === '' ? false : strtotime($previousUntil);
        if ($previous !== '' && $previous !== $key && $until !== false && ($now ?? time()) < $until
            && hash_equals(static::autoLoginToken($id, $hash, $previous), $cookie)) {
            return true;
        }

        return $key !== '' && ($now ?? time()) < strtotime(self::LEGACY_AUTOLOGIN_UNTIL) && hash_equals(md5($hash), $cookie);
    }

    /** Until when the "remember me" cookies made before AUTOLOGIN_KEY are accepted (30 days of a cookie). */
    public const string LEGACY_AUTOLOGIN_UNTIL = '2027-01-20';

    /** What the session keeps of the password, to end itself once it changes (sessionIsValid). */
    private static function passwordFingerprint(string $hash): string
    {
        return hash('sha256', $hash);
    }

    public function login($username, $pass, $cookie = null, $setOffline = null)
    {
        if (!($o = Db::query(
            [
                'SELECT login(:user, :pass) AS logged_in, counter, username, "password"
                FROM users
                WHERE LOWER(username) = LOWER(:user)', [
                    ':user' => $username,
                    ':pass' => $pass,
                ],
            ],
            Db::FETCH_OBJ
        )) || !$o->logged_in) {
            return false;
        }

        // login() replaced an old SHA1 hash, but its query still reads the old one: a session
        // started with that would end at the next page (checkSession)
        if (strlen($o->password) === 40) {
            return $this->loginAccount((int) $o->counter, $cookie, $setOffline);
        }

        $this->startSession($o, $cookie, $setOffline);

        return true;
    }

    /**
     * Logs in account $id without its password: for a caller that has another proof (the link
     * of an email verification).
     */
    public function loginAccount(int $id, $cookie = null, $setOffline = null): bool
    {
        if (!($o = Db::query(
            ['SELECT counter, username, "password" FROM users WHERE counter = :id', [':id' => $id]],
            Db::FETCH_OBJ
        ))) {
            return false;
        }

        $this->startSession($o, $cookie, $setOffline);

        return true;
    }

    /**
     * Wrong current passwords (isCurrentPassword) that a session may send: then it's logged
     * out, so that a session alone (stolen, or a computer left logged in) can't guess it.
     */
    public const MAX_WRONG_CURRENT_PASSWORDS = 5;

    /**
     * Whether $pass is the password of the logged account: asked to change the password or the
     * email address. Unlike the login() of the database, it doesn't migrate an old SHA1 hash: a
     * new hash would end this session (checkSession).
     */
    public function isCurrentPassword(string $pass): bool
    {
        if (!$this->isLogged() || $pass === '') {
            return false;
        }
        $o = Db::query(
            [
                'SELECT "password" = crypt(:pass, "password")
                    OR (length("password") = 40 AND "password" = encode(digest(:pass, \'SHA1\'), \'HEX\')) AS ok
                FROM users WHERE counter = :id',
                [':pass' => $pass, ':id' => $_SESSION['id']],
            ],
            Db::FETCH_OBJ
        );
        if ($o && $o->ok) {
            unset($_SESSION['wrong_current_passwords']);

            return true;
        }
        $_SESSION['wrong_current_passwords'] = ($_SESSION['wrong_current_passwords'] ?? 0) + 1;
        if ($_SESSION['wrong_current_passwords'] >= self::MAX_WRONG_CURRENT_PASSWORDS) {
            $this->logout();
        }

        return false;
    }

    /** @param object{counter: int, username: string, password: string} $o the account */
    private function startSession(object $o, $cookie, $setOffline): void
    {
        // a new session id: one the browser had before (fixation) doesn't become a logged one
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        if ($cookie) {
            $options = System::cookieOptions(time() + 2592000);
            setcookie('nerdz_id', (string) $o->counter, $options);
            setcookie('nerdz_u', static::autoLoginToken((int) $o->counter, $o->password), $options);
        }

        $_SESSION['logged'] = true;
        $_SESSION['id'] = $o->counter;
        $_SESSION['username'] = $o->username;
        $_SESSION['auth'] = self::passwordFingerprint($o->password);
        $_SESSION['lang'] = $this->getLanguage($o->counter);
        $_SESSION['board_lang'] = $this->getBoardLanguage($o->counter);
        $_SESSION['template'] = $this->getTemplate($o->counter);
        $_SESSION['mark_offline'] = $setOffline;

        // Delete user address from guests table
        Db::query(
            [
                'DELETE FROM guests WHERE remote_addr = :ip',
                [
                    ':ip' => IpUtils::getIP(),
                ],
            ],
            Db::NO_RETURN
        );
    }

    /**
     * Run on every page of a logged user: the session ends when its account is gone or its
     * password changed (a reset, the preferences: the other sessions of the account end with
     * it). Answers the motivation of the ban of the account, or false.
     */
    private function checkSession()
    {
        $o = Db::query(
            [
                'SELECT u."password", b."motivation" FROM "users" u LEFT JOIN "ban" b ON b."user" = u.counter
                WHERE u.counter = :id',
                [':id' => $_SESSION['id']],
            ],
            Db::FETCH_OBJ
        );
        if ($o === null) {
            return false; // the query failed: not a reason to log everybody out
        }

        if ($o !== false) {
            $fingerprint = self::passwordFingerprint($o->password);
            // a session started before the fingerprints: it gets the current one
            $_SESSION['auth'] ??= $fingerprint;
            if (hash_equals($_SESSION['auth'], $fingerprint)) {
                return $o->motivation ?: false;
            }
        }

        $this->logout();
        // the rest of the page is a guest's, in a new session
        $_SESSION = [];
        session_id(session_create_id());
        session_start();
        $_SESSION['template'] = $this->getTemplate();

        return false;
    }

    public function setBoardLanguage($lang)
    {
        if (!$this->isLogged()) {
            return false;
        }

        return Db::query(
            [
                'UPDATE "users" SET "board_lang" = :lang WHERE "counter" = :id',
                [
                    ':lang' => $lang,
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_ERRNO
        ) == Db::NO_ERRNO;
    }

    public function setLanguage($lang)
    {
        if (!$this->isLogged()) {
            return false;
        }

        return Db::query(
            [
                'UPDATE "users" SET "lang" = :lang WHERE "counter" = :id',
                [
                    ':lang' => $lang,
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_ERRNO
        ) == Db::NO_ERRNO;
    }

    public function getBasicInfo($id = null)
    {
        if ($this->isLogged() && $id === null) {
            $id = $_SESSION['id'];
        }

        if (is_string($id) && mb_strlen($id) >= Config\MIN_LENGTH_USER) { //id = username
            $id = $this->getId($id);
        }

        if (empty($id)) {
            return [];
        }

        $o = $this->getObject($id);
        $ret = [];
        $ret['username_n'] = $o->username;
        $ret['username4link_n'] = Utils::userLink($o->username);
        $ret['id_n'] = $id;
        $ret['name_n'] = ucfirst($o->name);
        $ret['surname_n'] = ucfirst($o->surname);
        $ret['avatar64_n'] = $this->getAvatar($id, 64);
        $ret['avatar128_n'] = $this->getAvatar($id, 128);
        $ret['canshowfollow_b'] = $this->isLogged() && $id !== $_SESSION['id'];
        $ret['canifollow_b'] = !$this->isFollowing($id);
        $ret['birthdate_n'] = $this->getDate(strtotime($o->birth_date));
        $ret['birthday_b'] = date('d-m', strtotime($o->birth_date)) == date('d-m', time());
        $ret['since_n'] = $this->getDate(strtotime($o->registration_time));

        return $ret + $this->getPresence($id);
    }

    public function getBoardLanguage($id = null)
    {
        $logged = $this->isLogged();

        if (!$logged && !$id) {
            return System::getBrowserLanguage();
        }

        if ($logged && ($id == $_SESSION['id'] || !$id)) {
            if (empty($_SESSION['board_lang'])) {
                if (!($o = Db::query(
                    [
                        'SELECT "board_lang" FROM "users" WHERE "counter" = :id',
                        [
                            ':id' => $id,
                        ],
                    ],
                    Db::FETCH_OBJ
                ))) {
                    return System::getBrowserLanguage();
                }

                if (empty($o->board_lang)) {
                    $_SESSION['board_lang'] = System::getBrowserLanguage();
                    $this->setBoardLanguage($_SESSION['board_lang']);
                } else {
                    $_SESSION['board_lang'] = $o->board_lang;
                }
            }

            return $_SESSION['board_lang'];
        }

        if (!($o = Db::query(
            [
                'SELECT "board_lang" FROM "users" WHERE "counter" = :id',
                [
                    ':id' => $id,
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return System::getBrowserLanguage();
        }

        return empty($o->board_lang) ? System::getBrowserLanguage() : $o->board_lang;
    }

    public function getLanguage($id = null)
    {
        $logged = $this->isLogged();

        if (!$id && !$logged) {
            return System::getBrowserLanguage();
        }

        if ($logged && ($id == $_SESSION['id'] || !$id)) {
            if (empty($_SESSION['lang'])) {
                if (!($o = Db::query(
                    [
                        'SELECT "lang" FROM "users" WHERE "counter" = :id',
                        [
                            ':id' => $id,
                        ],
                    ],
                    Db::FETCH_OBJ
                ))) {
                    return System::getBrowserLanguage();
                }

                if (empty($o->lang)) {
                    $_SESSION['lang'] = System::getBrowserLanguage();
                    $this->setLanguage($_SESSION['lang']);
                } else {
                    $_SESSION['lang'] = $o->lang;
                }
            }

            return $_SESSION['lang'];
        }

        if (!($o = Db::query(
            [
                'SELECT "lang" FROM "users" WHERE "counter" = :id',
                [
                    ':id' => $id,
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return System::getBrowserLanguage();
        }

        return empty($o->lang) ? System::getBrowserLanguage() : $o->lang;
    }

    public function getInteractions($id, $limit = 0)
    {
        if (!$this->isLogged()) {
            return [];
        }

        if ($limit) {
            $limit = Security::limitControl($limit, 20);
        }

        $objs = [];
        if (!($objs = Db::query(
            [
                'SELECT "type", "from", "to", extract(epoch from time) as time, pid, post_to
                FROM user_interactions(:me, :id) AS
                f("type" text, "from" int8, "to" int8, "time" timestamp without time zone, pid int8, post_to int8)
                ORDER BY f.time DESC'.($limit !== 0 ? " LIMIT {$limit}" : ''),
                [
                    ':me' => $_SESSION['id'],
                    ':id' => $id,
                ],
            ],
            Db::FETCH_OBJ,
            true
        ))) {
            return [];
        }

        $ret = [];
        for ($i = 0, $count = count($objs); $i < $count; ++$i) {
            $ret[$i]['type_n'] = $objs[$i]->type;
            $ret[$i]['fromid_n'] = $objs[$i]->from;
            $ret[$i]['from_n'] = static::getUsername($objs[$i]->from);
            $ret[$i]['from4link_n'] = Utils::userLink($ret[$i]['from_n']);
            $ret[$i]['toid_n'] = $objs[$i]->to;
            $ret[$i]['to_n'] = static::getUsername($objs[$i]->to);
            $ret[$i]['to4link_n'] = Utils::userLink($ret[$i]['to_n']);
            $ret[$i]['date_n'] = $this->getDate($objs[$i]->time);
            $ret[$i]['time_n'] = $this->getTime($objs[$i]->time);
            $ret[$i]['pid_n'] = $objs[$i]->pid;
            $ret[$i]['postto_n'] = static::getUsername($objs[$i]->post_to);
            $ret[$i]['link_n'] = Utils::userLink($ret[$i]['postto_n']).$objs[$i]->pid;
        }

        return $ret;
    }

    public function getFollowing($id, $limit = 0)
    {
        if ($limit) {
            $limit = Security::limitControl($limit, 20);
        }

        if (!($stmt = Db::query(
            [
                'SELECT "to" FROM "followers" f JOIN "users" u ON f.to = u.counter WHERE "from" = :id ORDER BY u.username'.($limit !== 0 ? " LIMIT {$limit}" : ''),
                [
                    ':id' => $id,
                ],
            ],
            Db::FETCH_STMT
        ))) {
            return [];
        }

        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function getFollowingUsername($id, $limit = 0, $startsWith = '')
    {
        if ($limit) {
            $limit = Security::limitControl($limit, 20);
        }

        if (!($stmt = Db::query(
            [
                'SELECT "username" FROM "followers" f JOIN "users" u ON f.to = u.counter WHERE "from" = :id '.($startsWith !== '' ? ' AND u.username ILIKE :startsWith ' : '').'ORDER BY u.username'.($limit !== 0 ? " LIMIT {$limit}" : ''),
                array_merge(
                    $startsWith !== '' ? [':startsWith' => "{$startsWith}%"] : [],
                    [
                        ':id' => $id,
                    ]
                ),
            ],
            Db::FETCH_STMT
        ))) {
            return [];
        }

        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function getFollowingCount($id)
    {
        if (!($o = Db::query(
            [
                'SELECT COUNT("to") AS cc FROM "followers" WHERE "from" = :id',
                [
                    ':id' => $id,
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return 0;
        }

        return $o->cc;
    }

    public function getFollowers($id, $limit = 0)
    {
        if ($limit) {
            $limit = Security::limitControl($limit, 20);
        }

        if (!($stmt = Db::query(
            [
                'SELECT "from" FROM "followers" f JOIN "users" u ON f.from = u.counter WHERE "to" = :id ORDER BY u.username'.($limit !== 0 ? " LIMIT {$limit}" : ''),
                [
                    ':id' => $id,
                ],
            ],
            Db::FETCH_STMT
        ))) {
            return [];
        }

        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function getFollowersCount($id)
    {
        if (!($o = Db::query(
            [
                'SELECT COUNT("from") AS cc FROM "followers" WHERE "to" = :id',
                [
                    ':id' => $id,
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return 0;
        }

        return $o->cc;
    }

    public function getFriends($id, $limit = 0)
    {
        if ($limit) {
            $limit = Security::limitControl($limit, 20);
        }

        if (!($stmt = Db::query(
            [
                'select "to" from (
                    select "to" from followers where "from" = :id) as f
                    inner join 
                    (select "from" from followers where "to" = :id) as e
                    on f.to = e.from
                    inner join users u on u.counter = f.to order by username'.($limit != 0 ? ' LIMIT '.$limit : ''),
                    [
                        ':id' => $id,
                    ],
                ],
            Db::FETCH_STMT
        ))) {
            return [];
        }

        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function getFriendsCount($id)
    {
        if (!($o = Db::query(
            [
                'select COUNT("to") AS cc from (
                    select "to" from followers where "from" = :id) as f
                    inner join 
                    (select "from" from followers where "to" = :id) as e
                    on f.to = e.from', [
                        ':id' => $id,
                    ],
                ],
            Db::FETCH_OBJ
        ))) {
            return 0;
        }

        return $o->cc;
    }

    public function getInterests($id)
    {
        if (!(
            $stmt = Db::query(
                [
                'SELECT "value"
                FROM "interests" i INNER JOIN "users" u
                ON u.counter = i.from
                WHERE u.counter = :id
                ORDER BY value', [
                    ':id' => $id,
                ],
            ],
                Db::FETCH_STMT
            )
        )) {
            return [];
        }

        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function follow($id, $prj = false)
    {
        if (!$this->isLogged()) {
            return Utils::$REGISTER_DB_MESSAGE;
        }

        if ($prj && !new Project()->isVisibleToMe($id)) {
            return 'ERROR';
        }

        $table = ($prj ? 'groups_' : '').'followers';

        return Db::query(
            [
                'INSERT INTO "'.$table.'"("to","from")
                SELECT :id, :me
                WHERE NOT EXISTS (SELECT 1 FROM "'.$table.'" WHERE "to" = :id AND "from" = :me)',
                    [
                        ':id' => $id,
                        ':me' => $_SESSION['id'],
                    ],
                ],
            Db::FETCH_ERRSTR
        );
    }

    public function defollow($id, $prj = false)
    {
        if (!$this->isLogged()) {
            return Utils::$REGISTER_DB_MESSAGE;
        }

        // defollow to remove from members, if member
        if ($prj) {
            $project = new Project($id);
            if (in_array($_SESSION['id'], $project->getMembers())) {
                return Db::query(
                    [
                        'DELETE FROM "groups_members" WHERE "to" = :id AND "from" = :me',
                        [
                            ':id' => $id,
                            ':me' => $_SESSION['id'],
                        ],
                    ],
                    Db::FETCH_ERRSTR
                );
            }
        }

        $table = ($prj ? 'groups_' : '').'followers';

        return Db::query(
            [
                'DELETE FROM "'.$table.'" WHERE "to" = :id AND "from" = :me',
                [
                    ':id' => $id,
                    ':me' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_ERRSTR
        );
    }

    public function bookmark($hpid, $prj = false)
    {
        if (!$this->isLogged()) {
            return Utils::$REGISTER_DB_MESSAGE;
        }

        if (!new Messages()->canSeePost($hpid, $prj)) {
            return 'ERROR';
        }

        $table = ($prj ? 'groups_' : '').'bookmarks';

        return Db::query(
            [
                'INSERT INTO "'.$table.'"("from","hpid")
                SELECT :from, :hpid
                WHERE NOT EXISTS (SELECT 1 FROM "'.$table.'" WHERE "from" = :from AND "hpid" = :hpid)',
                    [
                        ':from' => $_SESSION['id'],
                        ':hpid' => $hpid,
                    ],
                ],
            Db::FETCH_ERRSTR
        );
    }

    public function unbookmark($hpid, $prj = false)
    {
        if (!$this->isLogged()) {
            return Utils::$REGISTER_DB_MESSAGE;
        }

        $table = ($prj ? 'groups_' : '').'bookmarks';

        return Db::query(
            [
                'DELETE FROM "'.$table.'" WHERE "from" = :from AND "hpid" = :hpid',
                [
                    ':from' => $_SESSION['id'],
                    ':hpid' => $hpid,
                ],
            ],
            Db::FETCH_ERRSTR
        );
    }

    public function addInterest($interest)
    {
        if (!$this->isLogged()) {
            return Utils::$REGISTER_DB_MESSAGE;
        }

        return Db::query(
            [
                'INSERT INTO interests("from", "value") VALUES(:from, :value)', [
                    ':from' => $_SESSION['id'],
                    ':value' => htmlspecialchars($interest, ENT_QUOTES, 'UTF-8'),
                ],
            ],
            Db::FETCH_ERRSTR
        );
    }

    public function deleteInterest($interest)
    {
        if (!$this->isLogged()) {
            return Utils::$REGISTER_DB_MESSAGE;
        }

        return Db::query(
            [
                'DELETE FROM interests WHERE "from" = :from AND LOWER("value") = LOWER(:value)',
                [
                    ':from' => $_SESSION['id'],
                    // stored escaped, by addInterest
                    ':value' => htmlspecialchars($interest, ENT_QUOTES, 'UTF-8'),
                ],
            ],
            Db::FETCH_ERRSTR
        );
    }

    public function dontNotify($options = [], $prj = false)
    {
        if (!$this->isLogged()) {
            return Utils::$REGISTER_DB_MESSAGE;
        }

        extract($options);
        $hpid = !empty($hpid) ? $hpid : 0;
        if ($hpid == 0) {
            return Utils::$ERROR_DB_MESSAGE;
        }

        $from ??= 0;

        $table = ($prj ? 'groups_' : '');
        if ($from) {
            $table .= 'comments_no_notify';

            return Db::query(
                [
                    'INSERT INTO "'.$table.'"("from", "to", "hpid")
                    SELECT :from, :to, :hpid
                    WHERE NOT EXISTS (SELECT 1 FROM "'.$table.'" WHERE "from" = :from AND "to" = :to AND "hpid" = :hpid)',
                        [
                            ':from' => $from,
                            ':to' => $_SESSION['id'],
                            ':hpid' => $hpid,
                        ],
                    ],
                Db::FETCH_ERRSTR
            );
        }

        $table .= 'posts_no_notify';

        return Db::query(
            [
                'INSERT INTO "'.$table.'"("user", "hpid")
                SELECT :user, :hpid
                WHERE NOT EXISTS (SELECT 1 FROM "'.$table.'" WHERE "user" = :user AND "hpid" = :hpid)',
                    [
                        ':user' => $_SESSION['id'],
                        ':hpid' => $hpid,
                    ],
                ],
            Db::FETCH_ERRSTR
        );
    }

    public function reNotify($options = [], $prj = false)
    {
        if (!$this->isLogged()) {
            return Utils::$REGISTER_DB_MESSAGE;
        }

        extract($options);
        $hpid = !empty($hpid) ? $hpid : 0;
        if ($hpid == 0) {
            return Utils::$ERROR_DB_MESSAGE;
        }

        $from ??= 0;

        $table = ($prj ? 'groups_' : '');
        if ($from) {
            $table .= 'comments_no_notify';

            return Db::query(
                [
                    'DELETE FROM "'.$table.'" WHERE "from" = :from AND "to" = :to AND "hpid" = :hpid',
                    [
                        ':from' => $from,
                        ':to' => $_SESSION['id'],
                        ':hpid' => $hpid,
                    ],
                ],
                Db::FETCH_ERRSTR
            );
        }

        $table .= 'posts_no_notify';

        return Db::query(
            [
                'DELETE FROM "'.$table.'" WHERE "user" = :user AND "hpid" = :hpid',
                [
                    ':hpid' => $hpid,
                    ':user' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_ERRSTR
        );
    }

    public function lurk($hpid, $prj = false)
    {
        if (!$this->isLogged()) {
            return Utils::$REGISTER_DB_MESSAGE;
        }

        if (!new Messages()->canSeePost($hpid, $prj)) {
            return 'ERROR';
        }

        $table = ($prj ? 'groups_' : '').'lurkers';

        return Db::query(
            [
                'INSERT INTO "'.$table.'"("from","hpid")
                SELECT :from, :hpid
                WHERE NOT EXISTS (SELECT 1 FROM "'.$table.'" WHERE "from" = :from AND "hpid" = :hpid)',
                    [
                        ':from' => $_SESSION['id'],
                        ':hpid' => $hpid,
                    ],
                ],
            Db::FETCH_ERRSTR
        );
    }

    public function unlurk($hpid, $prj = false)
    {
        if (!$this->isLogged()) {
            return Utils::$REGISTER_DB_MESSAGE;
        }

        $table = ($prj ? 'groups_' : '').'lurkers';

        return Db::query(
            [
                'DELETE FROM "'.$table.'" WHERE "from" = :from AND "hpid" = :hpid',
                [
                    ':from' => $_SESSION['id'],
                    ':hpid' => $hpid,
                ],
            ],
            Db::FETCH_ERRSTR
        );
    }

    /**
     * Whether the user is online (online_b), and on what: a phone or a tablet (mobile_b), a computer
     * (desktop_b), both, or none when the client didn't say it. Who appears offline is on nothing.
     *
     * @return array{online_b: bool, mobile_b: bool, desktop_b: bool}
     */
    public function getPresence($id): array
    {
        $o = Db::query(
            [
                'SELECT '.self::PRESENCE_SQL.' FROM "users" WHERE "counter" = :id',
                [
                    ':id' => $id,
                ],
            ],
            Db::FETCH_OBJ
        );
        $online = $o && $o->online;

        return ['online_b' => $online, 'mobile_b' => $online && $o->mobile, 'desktop_b' => $online && $o->desktop];
    }

    public function isOnline($id): bool
    {
        return $this->getPresence($id)['online_b'];
    }

    /**
     * The users followed by the logged user that are online, as the API's stream sends them
     * (nerdz.presence): for the pages that are not connected to it.
     *
     * @return list<array{id: int, devices: list<string>}>|null null on error
     */
    public function getFollowingOnline(): ?array
    {
        $rows = Db::query(
            [
                'SELECT * FROM (SELECT "counter", '.self::PRESENCE_SQL.' FROM "users"
                WHERE "counter" IN (SELECT "to" FROM "followers" WHERE "from" = :id)) AS f
                WHERE "online" ORDER BY "counter"',
                [
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_STMT
        );
        if (!$rows) {
            return null;
        }

        $users = [];
        while (($o = $rows->fetch(\PDO::FETCH_OBJ))) {
            $users[] = [
                'id' => (int) $o->counter,
                'devices' => array_keys(array_filter(['mobile' => $o->mobile, 'desktop' => $o->desktop])),
            ];
        }

        return $users;
    }

    public function hasClosedProfile($id)
    {
        if (!($o = Db::query(
            [
                'SELECT "closed" FROM "profiles" WHERE "counter" = :id',
                [
                    ':id' => $id,
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return false;
        }

        return $o->closed;
    }

    public function getBlacklist()
    {
        if ((!$this->isLogged()) || (!($r = Db::query(
            [
                'SELECT "to" FROM "blacklist" WHERE "from" = :id',
                [
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_STMT
        )))) {
            return [];
        }

        return $r->fetchAll(PDO::FETCH_COLUMN);
    }

    public function hasInBlacklist($other)
    {
        if (!$this->isLogged()) {
            return false;
        }

        return $stmt = Db::query(
            [
                'SELECT 1 FROM "blacklist" WHERE "from" = :from AND "to" = :other',
                [
                    ':from' => $_SESSION['id'],
                    ':other' => $other,
                ],
            ],
            Db::ROW_COUNT
        );
    }

    public function isFollowing($id, $project = false)
    {
        if (!$this->isLogged()) {
            return false;
        }

        $table = ($project ? 'groups_' : '').'followers';

        return $stmt = Db::query(
            [
                'SELECT 1 FROM "'.$table.'" WHERE "from" = :from AND "to" = :other',
                [
                    ':from' => $_SESSION['id'],
                    ':other' => $id,
                ],
            ],
            Db::ROW_COUNT
        );
    }

    public function hasLocked($post, $project = false)
    {
        $table = ($project ? 'groups_' : '').'posts_no_notify';

        return
            $this->isLogged() &&
            Db::query(
                [
                    'SELECT "hpid" FROM "'.$table.'" WHERE "hpid" = :hpid AND "user" = :id',
                    [
                        ':hpid' => $post['hpid'],
                        ':id' => $_SESSION['id'],
                    ],
                ],
                Db::ROW_COUNT
            ) > 0
        ;
    }

    public function hasLurked($post, $project = false)
    {
        $table = ($project ? 'groups_' : '').'lurkers';

        return
            $this->isLogged() &&
            Db::query(
                [
                    'SELECT "hpid" FROM "'.$table.'" WHERE "hpid" = :hpid AND "from" = :id',
                    [
                        ':hpid' => $post['hpid'],
                        ':id' => $_SESSION['id'],
                    ],
                ],
                Db::ROW_COUNT
            ) > 0
        ;
    }

    public function hasBookmarked($post, $project = false)
    {
        $table = ($project ? 'groups_' : '').'bookmarks';

        return
            $this->isLogged() &&
            Db::query(
                [
                    'SELECT "hpid" FROM "'.$table.'" WHERE "hpid" = :hpid AND "from" = :id',
                    [
                        ':hpid' => $post['hpid'],
                        ':id' => $_SESSION['id'],
                    ],
                ],
                Db::ROW_COUNT
            ) > 0
        ;
    }

    public function getWhitelist($id)
    {
        if (!($stmt = Db::query(
            [
                'SELECT "to" FROM "whitelist" WHERE "from" = :id',
                [
                    ':id' => $id,
                ],
            ],
            Db::FETCH_STMT
        ))) {
            return false;
        }

        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    public function isLogged()
    {
        return isset($_SESSION['logged']) && $_SESSION['logged'];
    }

    public function getObject($id)
    {
        if (!is_numeric($id)) {
            return false;
        }
        $id = intval($id);
        if (!$id) {
            return false;
        }

        return Db::query(
            [
                'SELECT * FROM "users" u JOIN "profiles" p ON u.counter = p.counter WHERE p.counter = :id',
                [
                    ':id' => $id,
                ],
            ],
            Db::FETCH_OBJ
        );
    }

    /**
     * The proof, for the API, that the user approved this OAuth2 request on the authorize page:
     * "<expires>.<mac>", mac the hex HMAC-SHA256, keyed with the user's password hash, of
     * "<id>|<client_id>|<redirect_uri>|<scope>|<expires>". Bound to the request and valid for
     * 10 minutes, so a leaked one (it travels in a URL) authorizes nothing else. The API checks
     * it in oauth2.ValidAuthorizedCode (nerdz-api): keep the two in step.
     */
    public static function authorizedCode($id, string $clientId, string $redirectUri, string $scope, ?int $expires = null)
    {
        if (!($o = Db::query(
            [
                'SELECT password FROM users WHERE counter = :id',
                [
                    ':id' => $id,
                ],
            ],
            Db::FETCH_OBJ
        )) || !is_string($o->password) || $o->password === '') {
            return false;
        }

        return static::signAuthorizedCode((int) $id, $o->password, $clientId, $redirectUri, $scope, $expires ?? time() + 600);
    }

    public static function signAuthorizedCode(int $id, string $passwordHash, string $clientId, string $redirectUri, string $scope, int $expires): string
    {
        return $expires.'.'.hash_hmac('sha256', "{$id}|{$clientId}|{$redirectUri}|{$scope}|{$expires}", $passwordHash);
    }

    public function getEmail($id)
    {
        if (!($o = Db::query(
            [
                'SELECT "email" FROM "users" WHERE "counter" = :id',
                [
                    ':id' => $id,
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return false;
        }

        return $o->email;
    }

    /** @var array<int, array{string, string}> the email and users.avatar of the users of this request */
    private static array $avatars = [];

    /**
     * The address of the profile picture of $id, a square of $side pixels (one of
     * Media::AVATAR_SIDES), escaped for HTML: the one they set on the media host, or its default
     * one when they removed it; the one of Gravatar for who never set any.
     */
    public function getAvatar($id, int $side): string
    {
        $id = (int) $id;
        if (!isset(self::$avatars[$id])) {
            $o = Db::query(['SELECT "email", "avatar" FROM "users" WHERE "counter" = :id', [':id' => $id]], Db::FETCH_OBJ);
            self::$avatars[$id] = $o ? [(string) $o->email, (string) $o->avatar] : ['', ''];
        }
        [$email, $avatar] = self::$avatars[$id];

        return self::avatarUrl($email, $avatar, $side);
    }

    /** As getAvatar, from the columns email and avatar of the user: for the lists that read them. */
    public static function avatarUrl(string $email, string $avatar, int $side): string
    {
        return Media::avatarUrl($avatar, $side)
            ?? 'https://www.gravatar.com/avatar/'.md5(strtolower($email)).'?d=mm&amp;s='.$side;
    }

    /** Whether $id removed their profile picture: there is nothing left to remove. */
    public function hasDefaultAvatar($id): bool
    {
        return $this->getAvatar($id, 64) === Media::avatarUrl('avatar', 64);
    }

    public function getId($username = null)
    {
        if ($this->isLogged() && ($username === null)) {
            return $_SESSION['id'];
        }

        if (!($id = Db::query(
            [
                'SELECT "counter" FROM "users" WHERE LOWER("username") = LOWER(:username)',
                [
                    ':username' => htmlspecialchars($username, ENT_QUOTES, 'UTF-8'),
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return 0;
        }

        return $id->counter;
    }

    public function getKarma($type, $id = null)
    {
        if ($this->isLogged() && !$id) {
            $id = $_SESSION['id'];
        }

        $prefix = $type == 'comment' ? $type.'_' : '';

        if (!($sum = Db::query(
            [
                "SELECT
                (SELECT COALESCE(SUM(vote), 0) FROM {$prefix}thumbs WHERE \"to\" = :id) +
                (SELECT COALESCE(SUM(vote), 0) FROM groups_{$prefix}thumbs WHERE \"to\" = :id)
                AS c", [
                    ':id' => $id,
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return 0;
        }

        return $sum->c;
    }

    // template for guests (and fallback): Nerdz Minimal
    public const DEFAULT_TEMPLATE = '1';

    public function getMobileTemplate($id = null)
    {
        $default_template = static::DEFAULT_TEMPLATE;
        $logged = $this->isLogged();

        if (!$id && !$logged) {
            return $default_template;
        } //default

        if (!$id) { // logged
            if (!isset($_SESSION['template'])) {
                if (!($o = Db::query(
                    [
                        'SELECT "mobile_template" FROM "profiles" WHERE "counter" = :id',
                        [
                            ':id' => $_SESSION['id'],
                        ],
                    ],
                    Db::FETCH_OBJ
                ))) {
                    return $default_template;
                }

                $_SESSION['template'] = $o->mobile_template;

                return $_SESSION['template'];
            } else {
                return $_SESSION['template'];
            }
        }

        if (!($o = Db::query(
            [
                'SELECT "mobile_template" FROM "profiles" WHERE "counter" = :id',
                [
                    ':id' => $id,
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return $default_template;
        }

        return $o->mobile_template;
    }

    public function getTemplate($id = null)
    {
        if (static::isOnMobileHost() || static::comeFromMobileHost()) {
            return $this->getMobileTemplate($id);
        }

        $logged = $this->isLogged();

        if (!$id && !$logged) {
            return static::DEFAULT_TEMPLATE;
        } //default

        if (!$id) { // logged
            if (!isset($_SESSION['template'])) {
                if (!($o = Db::query(
                    [
                        'SELECT "template" FROM "profiles" WHERE "counter" = :id',
                        [
                            ':id' => $_SESSION['id'],
                        ],
                    ],
                    Db::FETCH_OBJ
                ))) {
                    return false;
                }

                $_SESSION['template'] = $o->template;

                return $_SESSION['template'];
            } else {
                return $_SESSION['template'];
            }
        }

        if (!($o = Db::query(
            [
                'SELECT "template" FROM "profiles" WHERE "counter" = :id',
                [
                    ':id' => $id,
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return '0';
        }

        return $o->template;
    }

    private function getTimezone($id = null)
    {
        if (!$this->isLogged()) {
            return  'UTC';
        }

        if (!$id && isset($_SESSION['timezone'])) {
            return $_SESSION['timezone'];
        }

        if (!$id) {
            $id = $_SESSION['id'];
        }

        if (!($o = Db::query(
            [
                'SELECT "timezone" FROM "users" WHERE "counter" = :id',
                [
                    ':id' => $id,
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return 'UTC';
        }

        if ($id ==  $_SESSION['id']) {
            $_SESSION['timezone'] = $o->timezone;
        }

        return $o->timezone;
    }

    private function getDateFormat($id = null)
    {
        $default = 'Y/m/d';
        if (!$this->isLogged()) {
            return  $default;
        }

        if (!$id && isset($_SESSION['dateformat'])) {
            return $_SESSION['dateformat'];
        }

        if (!$id) {
            $id = $_SESSION['id'];
        }

        if ($id ==  $_SESSION['id'] && isset($_SESSION['dateformat'])) {
            return $_SESSION['dateformat'];
        }

        if (!($o = Db::query(
            [
                'SELECT "dateformat" FROM "profiles" WHERE "counter" = :id',
                [
                    ':id' => $id,
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return $default;
        }

        $_SESSION['dateformat'] = $o->dateformat;

        return $o->dateformat;
    }

    public function getTime($timestamp)
    {
        $timezone = $this->getTimezone($this->isLogged() ? $_SESSION['id'] : 0);
        $date = new \DateTime();
        $date->setTimestamp(intval($timestamp));
        $date->setTimeZone(new \DateTimeZone($timezone));

        return $date->format('H:i');
    }

    public function getDate($timestamp)
    {
        $id = $this->isLogged() ? $_SESSION['id'] : 0;

        return Dates::label(intval($timestamp), $this->getTimezone($id), $this->getDateFormat($id), $this->lang('TODAY'));
    }

    private function autoLogin()
    {
        if ($this->isLogged()) {
            return false;
        }

        //This session variable MUST be defined either if logged or not
        $_SESSION['template'] = $this->getTemplate();

        //If there are no cookie, no autologin
        if (!isset($_COOKIE['nerdz_u']) || !isset($_COOKIE['nerdz_id']) || !is_numeric($_COOKIE['nerdz_id'])) {
            return false;
        }

        if (!is_string($_COOKIE['nerdz_u'])) {
            return false;
        }

        if (($obj = Db::query(
            [
                'SELECT counter, username, "password" FROM "users" WHERE "counter" = :id',
                [
                    ':id' => $_COOKIE['nerdz_id'],
                ],
            ],
            Db::FETCH_OBJ
        )) && static::isAutoLoginToken($_COOKIE['nerdz_u'], (int) $obj->counter, $obj->password)
        ) {
            // the cookie is made again: one of before AUTOLOGIN_KEY (or of its previous key)
            // becomes one of the key
            $this->startSession($obj, true, false);

            return true;
        }

        return false;
    }

    // phpcs:ignore Generic.Metrics.CyclomaticComplexity
    public function parseDbMessage($msg, $otherInfo = '')
    {
        // [status, language string]: what the methods that need a login answer to a guest
        // (Utils::$REGISTER_DB_MESSAGE, Utils::$ERROR_DB_MESSAGE)
        if (is_array($msg)) {
            return [$msg[0] ?? 'error', $this->lang(is_string($msg[1] ?? null) ? $msg[1] : 'ERROR').($otherInfo != '' ? ': '.$otherInfo : '')];
        }

        $msg = trim((string) $msg);
        if ($otherInfo != '') {
            $otherInfo = ': '.$otherInfo;
        }

        $okRet = ['ok', 'OK'];
        if (Db::NO_ERRSTR == $msg) {
            return $okRet;
        }

        if (str_contains($msg, '~')) { // flood with time
            $exp = explode('~', $msg);

            return ['error', $this->lang('WAIT').' '.trim($exp[1])];
        }

        $matches = [];
        preg_match("#error:\s*(.*)#i", $msg, $matches);
        $match = isset($matches[1]);
        if ($match) {
            if ($matches[1] == 'FLOOD') { // flood without time. Translation is useless
                return ['error', 'Flood'.$otherInfo];
            } elseif (stripos($matches[1], 'unique') !== false) {
                if (preg_match("#detail:\s+key\s+\((.+?)\)#i", $msg, $matches)) {
                    return ['error', $this->lang('email' == trim(strtolower($matches[1])) ? 'MAIL_EXISTS' : 'USERNAME_EXISTS')];
                }
            }
        }

        // the triggers raise language strings (CLOSED_FIELD, ...); any other error of the
        // database (a foreign key, a type) is the generic one, not a string to look up
        $key = $match ? trim($matches[1]) : 'ERROR';

        return ['error', htmlspecialchars($this->lang($this->hasLang($key) ? $key : 'ERROR'), ENT_QUOTES, 'UTF-8').$otherInfo];
    }

    public function setPush($id, $value)
    {
        if (!is_bool($value) || !is_numeric($id)) {
            return false;
        }

        return Db::query(['UPDATE "profiles" SET "push" = :val WHERE "counter" = :user', [':user' => $id, ':val' => $value]]) ? true : false;
    }

    public function wantsPush($id)
    {
        if (!($o = Db::query(['SELECT "push" FROM "profiles" WHERE "counter" = :user', [':user' => $id]], Db::FETCH_OBJ))) {
            return false;
        }

        return $o->push;
    }

    public static function getUsername($id = null)
    {
        if (isset($_SESSION['logged']) && $_SESSION['logged'] && (($id === null) || $id == $_SESSION['id'])) {
            return $_SESSION['username'];
        }

        $field = is_numeric($id) ? 'counter' : 'email';

        if (!($o = Db::query(
            [
                'SELECT "username" FROM "users" WHERE "'.$field.'" = :id',
                [
                    ':id' => $id,
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return false;
        }

        return $o->username;
    }
}
