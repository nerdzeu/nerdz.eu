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
use PDOException;

require_once __DIR__.'/Autoload.class.php';

class Db
{
    private static $instance;
    public $dbh;

    public const NO_ERRSTR = '';
    public const NO_ERRNO = -1;
    /** What FETCH_ERRSTR and FETCH_ERRNO answer for a query that failed without a statement's error. */
    public const FAILED_ERRSTR = 'error: ERROR';
    public const FAILED_ERRNO = 0;

    public const FETCH_OBJ = 1;
    public const FETCH_STMT = 2;
    public const FETCH_ERRNO = 3;
    public const ROW_COUNT = 4;
    public const NO_RETURN = 5;
    public const FETCH_ERRSTR = 6;

    private function __construct()
    {
        $this->dbh = new PDO(
            'pgsql:host='.Config\POSTGRESQL_HOST.';dbname='.Config\POSTGRESQL_DATA_NAME.';port='.Config\POSTGRESQL_PORT,
            Config\POSTGRESQL_USER,
            Config\POSTGRESQL_PASS
        );

        $this->dbh->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        $this->dbh->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        // Fetch the IDs for special profiles/projects
        $cache = Config\SITE_HOST.'special-ids';
        if (!($specialIds = Utils::apcu_get($cache))) {
            $specialIds = Utils::apcu_set($cache, function () {
                try {
                    $stmt = $this->dbh->query('SELECT * FROM special_users');
                    $userIds = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

                    $stmt = $this->dbh->query('SELECT * FROM special_groups');
                    $projectsIds = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

                    return [
                        'USER' => $userIds,
                        'PROJECT' => $projectsIds,
                    ];
                } catch (PDOException $e) {
                    static::dumpException($e);
                    http_response_code(503);
                    die('Database error');
                }
            }, 86400);
        }

        Config::add('USERS_NEWS', $specialIds['USER']['GLOBAL_NEWS']);
        Config::add('DELETED_USERS', $specialIds['USER']['DELETED']);
        Config::add('ISSUE_BOARD', $specialIds['PROJECT']['ISSUE']);
        Config::add('PROJECTS_NEWS', $specialIds['PROJECT']['GLOBAL_NEWS']);
    }

    private static function getInstance()
    {
        if (empty(self::$instance)) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public static function getDb()
    {
        return self::getInstance()->dbh;
    }

    public static function dumpException($e, $moredata = false)
    {
        System::dumpError((($moredata != false) ? "{$moredata}: " : '').$e->getMessage());
    }

    /**
     * Executes a query.
     * Its return value varies according to the $action parameter, which should
     * be a constant member of Db.
     *
     * On failure the exception is logged and null is returned (FETCH_ERRNO
     * and FETCH_ERRSTR return the driver's error code/message when available).
     *
     * @param string|array{string, array<mixed>} $query  SQL, or [SQL, parameters] for a prepared statement
     * @param self::FETCH_*|self::ROW_COUNT|self::NO_RETURN $action
     * @param bool $all with FETCH_OBJ: fetch every row instead of the first one
     *
     * @return ($action is self::FETCH_STMT ? \PDOStatement|null : ($action is self::FETCH_OBJ ? ($all is false ? object|false|null : list<object>|null) : ($action is self::ROW_COUNT ? int|null : ($action is self::NO_RETURN ? true|null : ($action is self::FETCH_ERRSTR ? string : int|string|false|null)))))
     */
    // phpcs:ignore Generic.Metrics.CyclomaticComplexity
    public static function query($query, $action = self::NO_RETURN, $all = false)
    {
        $stmt = null; //PDO statement

        try {
            if (is_string($query)) {
                $stmt = static::getDb()->query($query);
            } else {
                $stmt = static::getDb()->prepare($query[0]);
                $stmt->execute($query[1]);
            }
        } catch (PDOException $e) {
            static::dumpException($e, $_SERVER['REQUEST_URI'].', '.$e->getTraceAsString());

            // an error must never read as a success: the callers compare with NO_ERRNO and
            // NO_ERRSTR, and null == '' (a connection that failed, no statement, was "OK")
            if ($action == static::FETCH_ERRNO) {
                return $stmt?->errorInfo()[1] ?? static::FAILED_ERRNO;
            }
            if ($action == static::FETCH_ERRSTR) {
                $error = $stmt?->errorInfo()[2] ?? null;

                return is_string($error) && $error !== '' ? $error : static::FAILED_ERRSTR;
            }

            return null;
        }
        return match ($action) {
            static::FETCH_ERRNO => static::NO_ERRNO,
            static::FETCH_STMT => $stmt,
            static::FETCH_OBJ => ($all === false) ? $stmt->fetch(PDO::FETCH_OBJ) : $stmt->fetchAll(PDO::FETCH_OBJ),
            static::ROW_COUNT => $stmt->rowCount(),
            static::NO_RETURN => true,
            static::FETCH_ERRSTR => static::NO_ERRSTR,
            default => false,
        };
    }
}
