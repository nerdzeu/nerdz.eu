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

class Search
{
    private $user;
    private $project;
    private $messages;

    public function __construct()
    {
        $this->user = new User();
        $this->project = new Project();
        $this->messages = new Messages();
    }

    private function byName($contains, $limit, $project = false)
    {
        if ($limit) {
            $limit = Security::limitControl($limit, 20);
        }

        if (!$project) {
            $table = 'users';
            $field = 'username';
            $fetcher = $this->user;
        } else {
            $table = 'groups';
            $field = 'name';
            $fetcher = $this->project;
        }

        $listed = $project ? Project::listed($this->user->isLogged() ? (int) $_SESSION['id'] : 0) : 'TRUE';

        if (!($stmt = Db::query(
            [
                'SELECT "'.$field.'" FROM "'.$table.'" g WHERE '.$listed.' AND g.'.$field.' ILIKE :contains ORDER BY g.'.$field.' LIMIT '.$limit,
                [
                    ':contains' => "%{$contains}%",
                ],
            ],
            Db::FETCH_STMT
        ))) {
            return [];
        }

        $elements = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $ret = [];
        foreach ($elements as $u) {
            $ret[] = $fetcher->getBasicInfo(html_entity_decode($u, ENT_QUOTES, 'UTF-8'));
        }

        return $ret;
    }

    public function username($contains, $limit)
    {
        return $this->byName($contains, $limit);
    }

    public function projectName($contains, $limit)
    {
        return $this->byName($contains, $limit, true);
    }

    /**
     * The posts of the users with the hashtag, that $viewer (0: a guest) can open: as
     * Messages::canSeePost.
     *
     * @param string $blacklist the ids of the users in the blacklist of the viewer, or ''
     */
    private static function taggedProfilePosts(int $viewer, string $blacklist, bool $oneBoard): string
    {
        return 'SELECT p.hpid, p.from, p.to, p.closed, p.lang, p.news, p."time" AS posted, p.message, p.pid, false as "group"
            FROM posts p INNER JOIN (select u_hpid FROM tagged_posts) AS pc ON pc.u_hpid = p.hpid
            WHERE TRUE'
            .($oneBoard ? ' AND p."to" = :board' : '')
            .($blacklist !== '' ? ' AND p."from" NOT IN ('.$blacklist.') AND p."to" NOT IN ('.$blacklist.')' : '')
            .($viewer === 0 ? ' AND p."to" NOT IN (SELECT counter FROM users WHERE private IS TRUE)' : '');
    }

    /** The same, for the posts of the projects: as Project::canSee. */
    private static function taggedProjectPosts(int $viewer, string $blacklist, bool $oneBoard): string
    {
        return 'SELECT gp.hpid, gp.from, gp.to, gp.closed, gp.lang, gp.news, gp."time" AS posted, gp.message, gp.pid, true as "group"
            FROM "groups_posts" gp INNER JOIN (select g_hpid FROM tagged_posts) AS pc ON pc.g_hpid = gp.hpid
            WHERE TRUE'
            .($oneBoard ? ' AND gp."to" = :board' : '')
            .($blacklist !== '' ? ' AND gp."from" NOT IN ('.$blacklist.')' : '')
            .' AND gp.to IN (SELECT g.counter FROM groups g WHERE '.(
                $viewer === 0
                ? 'g.visible IS TRUE AND g.private IS FALSE'
                : 'g.visible IS TRUE OR g.counter IN (
                    SELECT "to" FROM groups_members WHERE "from" = :viewer
                    UNION ALL
                    SELECT "to" FROM groups_owners WHERE "from" = :viewer)'
            ).')';
    }

    /**
     * The posts with the hashtag $tag, the newest first.
     * Posts of the users and of the projects are in the same list but have separate ids: the
     * last post of the previous page is $hpid with its kind, $project.
     *
     * @param int|string|false $board only the posts of this board (of a project when $project, else of a user)
     */
    public function topic($tag, $limit, $hpid = 0, bool $project = false, $board = false)
    {
        $viewer = $this->user->isLogged() ? (int) $_SESSION['id'] : 0;
        $blacklist = implode(',', $this->user->getBlacklist());
        $posts = [];
        if (!$board || !$project) {
            $posts[] = '('.self::taggedProfilePosts($viewer, $blacklist, (bool) $board).')';
        }
        if (!$board || $project) {
            $posts[] = '('.self::taggedProjectPosts($viewer, $blacklist, (bool) $board).')';
        }

        $query = 'with tagged_posts(u_hpid, g_hpid) as (
            select distinct u_hpid, g_hpid from posts_classification
            where lower(tag) = lower(:tag))
            SELECT t.*, EXTRACT(EPOCH FROM t.posted) AS time FROM ('.implode(' UNION ALL ', $posts).') AS t ';

        if ($hpid) {
            $query .= ' WHERE (t.posted, t."group", t.hpid) < (
                SELECT "time", '.($project ? 'TRUE' : 'FALSE').', hpid FROM "'.($project ? 'groups_' : '').'posts" WHERE hpid = :hpid) ';
        }
        $query .= ' ORDER BY t.posted DESC, t."group" DESC, t.hpid DESC LIMIT '.$limit;

        if (!($result = Db::query(
            [
                $query,
                array_merge(
                    [':tag' => $tag],
                    $viewer === 0 || ($board && !$project) ? [] : [':viewer' => $viewer],
                    $hpid ? [':hpid' => $hpid] : [],
                    $board ? [':board' => $board] : []
                ),
            ],
            Db::FETCH_STMT
        ))
        ) {
            return [];
        }

        $c = 0;
        $ret = [];
        while (($row = $result->fetch(PDO::FETCH_OBJ))) {
            $ret[$c] = $this->messages->getPost(
                $row,
                [
                    'project' => $row->group,
                    'truncate' => true,
                ]
            );
            ++$c;
        }
        $this->log($tag);

        // a hashtag in a comment tags the post: the comments with the hashtag
        return $this->messages->addMatchedComments($ret, $tag);
    }

    private function log($tag)
    {
        if ($this->user->isLogged()) {
            Db::query([
                'INSERT INTO searches("from", "value") VALUES(:id, :search)',
                [
                    ':id' => $this->user->getId(),
                    ':search' => $tag,
                ],
            ], Db::NO_RETURN);
        }
    }
}
