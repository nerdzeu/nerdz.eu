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

    public function topic($tag, $limit, $hpid = 0)
    {
        $imp_blist = implode(',', $this->user->getBlacklist());

        $query = 'with tagged_posts(u_hpid, g_hpid) as (
            select u_hpid, g_hpid from posts_classification
            where lower(tag) = lower(:tag)) ';

        $query .= ' SELECT * FROM ( (SELECT p.hpid, p.from, p.to, p.closed, p.lang, p.news, EXTRACT(EPOCH FROM p."time") AS time, p.message, p.pid, false as "group"
                    FROM posts p INNER JOIN (select u_hpid FROM tagged_posts) AS pc
                    ON pc.u_hpid = p.hpid WHERE TRUE ';

        if (!empty($imp_blist)) {
            $query .= ' AND p."from" NOT IN ('.$imp_blist.') AND p."to" NOT IN ('.$imp_blist.') ';
        }
        // the posts these readers could not open (Messages::canSeePost, Project::canSee)
        $viewer = $this->user->isLogged() ? (int) $_SESSION['id'] : 0;
        if ($viewer === 0) {
            $query .= ' AND p."to" NOT IN (SELECT counter FROM users WHERE private IS TRUE) ';
        }

        $query .= ') union (
                   SELECT gp.hpid, gp.from, gp.to, gp.closed, gp.lang, gp.news, EXTRACT(EPOCH FROM gp."time") AS time, gp.message, gp.pid, true as "group"
                    FROM "groups_posts" gp INNER JOIN (select g_hpid FROM tagged_posts) AS pc
                    ON pc.g_hpid = gp.hpid ';

        if (!empty($imp_blist)) {
            $query .= ' WHERE gp."from" NOT IN ('.$imp_blist.')';
        } else {
            $query .= ' WHERE TRUE';
        }

        $query .= ' AND gp.to IN (SELECT g.counter FROM groups g WHERE '.(
            $viewer === 0
            ? 'g.visible IS TRUE AND g.private IS FALSE'
            : 'g.visible IS TRUE OR g.counter IN (
                SELECT "to" FROM groups_members WHERE "from" = :viewer
                UNION ALL
                SELECT "to" FROM groups_owners WHERE "from" = :viewer)'
        ).') )) AS t ';

        if ($hpid) {
            $query .= ' WHERE t.hpid < :hpid ';
        }
        $query .= ' ORDER BY t.time DESC LIMIT '.$limit;

        if (!($result = Db::query(
            [
                $query,
                array_merge(
                    [':tag' => $tag],
                    $viewer === 0 ? [] : [':viewer' => $viewer],
                    $hpid ? [':hpid' => $hpid] : []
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
