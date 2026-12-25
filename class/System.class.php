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

use PDOException;

require_once __DIR__.'/Autoload.class.php';

class System
{
    public static function getSafeCookieDomainName()
    {
        // use a simple algorithm to determine the common parts between
        // Config\MOBILE_HOST and Config\SITE_HOST.
        // cookies are not bound to ports: drop the port of hosts like www.local.nerdz.eu:8080
        $mobile_host = explode('.', preg_replace('/:\d+$/', '', Config\MOBILE_HOST));
        $site_host = explode('.', preg_replace('/:\d+$/', '', Config\SITE_HOST));
        $chost = [];
        for ($i = 0; $i < min(count($site_host), count($mobile_host)); ++$i) {
            $sh_k = count($site_host)   - $i;
            $mh_k = count($mobile_host) - $i;
            if (isset($site_host[--$sh_k]) && isset($mobile_host[--$mh_k]) && $site_host[$sh_k] == $mobile_host[$mh_k]) {
                array_unshift($chost, $site_host[$sh_k]);
            } else {
                break;
            }
        }
        // accept at least a domain with one dot (x.y), because
        // chrome does not accept point-less (heh) domains for cookie usage.
        // this also handles localhost.
        return count($chost) > 1 ? implode('.', $chost) : null;
    }

    /**
     * The options of every cookie of the site: on the domain of both hosts, never for scripts,
     * only over https when the site is (SITE_SCHEME), and not sent by the requests of other
     * sites but the links to this one (SameSite=Lax).
     *
     * @return array{expires: int, path: string, domain: ?string, secure: bool, httponly: bool, samesite: string}
     */
    public static function cookieOptions(int $expires = 0): array
    {
        return [
            'expires' => $expires,
            'path' => '/',
            'domain' => static::getSafeCookieDomainName(),
            'secure' => static::getScheme() === 'https',
            'httponly' => true,
            'samesite' => 'Lax',
        ];
    }

    public static function getScheme()
    {
        return Config\SITE_SCHEME === 'http' ? 'http' : 'https';
    }

    public static function getCurrentHostAddress()
    {
        $port = "";
        if ($_SERVER['SERVER_PORT'] != 443 && $_SERVER['SERVER_PORT'] != 80) {
            $port = $_SERVER['SERVER_PORT'];
        }
        $scheme = self::getScheme();
        return "{$scheme}://{$_SERVER['SERVER_NAME']}".($port ? ":{$port}" : '').'/';
    }

    public static function getResourceDomain()
    {
        return self::getScheme().'://'.(empty(Config\STATIC_HOST) ? Config\SITE_HOST : Config\STATIC_HOST);
    }

    public static function getAvailableLanguages($long = null)
    {
        $cache = 'AvailableLanguages'.Config\SITE_HOST;
        if (!($ret = Utils::apcu_get($cache))) {
            $ret = Utils::apcu_set($cache, function () {
                //on error return en
                if (!($fp = fopen($_SERVER['DOCUMENT_ROOT'].'/data/languages.csv', 'r'))) {
                    return ['en' => 'English'];
                }

                $ret = [];
                while (false !== ($row = fgetcsv($fp, 0, ',', '"', '\\'))) {
                    $ret[$row[0]] = htmlspecialchars($row[1], ENT_QUOTES, 'UTF-8');
                }

                fclose($fp);
                ksort($ret);

                return $ret;
            }, 3600);
        }

        return $long ? $ret : array_keys($ret);
    }

    private static function getAcceptLanguagePreference()
    {
        if (isset($_SERVER['HTTP_ACCEPT_LANGUAGE'])) {
            $langs = [];
            $lang_parse = [];

            // break up string into pieces (languages and q factors)
            preg_match_all('/([a-z]{1,8}(-[a-z]{1,8})?)\s*(;\s*q\s*=\s*(1|0\.[0-9]+))?/i', $_SERVER['HTTP_ACCEPT_LANGUAGE'], $lang_parse);

            if (!empty($lang_parse[1])) {
                // create a list like "en" => 0.8
                $langs = array_combine($lang_parse[1], $lang_parse[4]);

                // set default to 1 for any without q factor
                foreach ($langs as $lang => $val) {
                    if (empty($val)) {
                        $langs[$lang] = 1;
                    }
                }
            }
            // sort list based on value
            arsort($langs, SORT_NUMERIC);

            return $langs;
        }

        return ['en' => 1]; //english on error/default
    }

    public static function getBrowserLanguage()
    {
        $langpref = self::getAcceptLanguagePreference();
        $avail = static::getAvailableLanguages();

        foreach ($langpref as $lang => $val) {
            foreach ($avail as $av) {
                if (str_contains($lang, $av)) {
                    return $av;
                }
            }
        }

        return 'en'; // should never reach this line
    }

    public static function getAvailableTemplates()
    {
        $root = $_SERVER['DOCUMENT_ROOT'].'/tpl/';
        // the directory mtime changes when a template is added or removed:
        // keying on it makes a new template show up without waiting for the TTL
        $tplListK = Config\SITE_HOST.'tpl-list-'.(int) @filemtime($root);

        if (($ret = Utils::apcu_get($tplListK))) {
            return $ret;
        }

        return Utils::apcu_set($tplListK, function () use ($root) {
            $ret = [];
            foreach (scandir($root) as $val) {
                if ($val[0] === '.' || !is_file($root.$val.'/NAME')) {
                    continue;
                }
                $ret[] = [
                    'number' => $val,
                    'name' => trim(file_get_contents($root.$val.'/NAME')),
                ];
            }

            return $ret;
        }, 5400);
    }

    public static function dumpError($string)
    {
        $path = $_SERVER['DOCUMENT_ROOT'].'/data/error.log';
        file_put_contents($path, date('d-m-Y H:i').": {$string}\n", FILE_APPEND);
    }

    public static function upsertGuest()
    {
        try {
            Db::getDb()->beginTransaction();
            // guests are only counted for "online now" (last 4 minutes): don't keep their address for longer than a day
            Db::getDb()->exec("DELETE FROM guests WHERE last < timezone('utc', now()) - INTERVAL '1 day'");
            $stmt = Db::getDb()->prepare('UPDATE guests SET last = NOW() WHERE remote_addr = :ip');
            $stmt->execute([':ip' => IpUtils::getIp()]);

            $stmt = Db::getDb()->prepare(
                'INSERT INTO guests(remote_addr, http_user_agent)
                SELECT :ip, :ua
                WHERE NOT EXISTS (SELECT 1 FROM guests WHERE remote_addr = :ip)'
            );
            $stmt->execute(
                [
                    ':ip' => IpUtils::getIp(),
                    ':ua' => isset($_SERVER['HTTP_USER_AGENT']) ? htmlspecialchars($_SERVER['HTTP_USER_AGENT'], ENT_QUOTES, 'UTF-8') : '',
                ]
            );
            Db::getDb()->commit();
        } catch (PDOException $e) {
            if (Db::getDb()->inTransaction()) {
                Db::getDb()->rollBack();
            }
            Db::dumpException($e);
        }
    }
}
