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

require_once __DIR__.'/Autoload.class.php';
require_once __DIR__.'/vendor/autoload.php';
use PDO;

final class Pms extends Messages
{
    public function __construct()
    {
        parent::__construct();
    }

    public function send($to, $message)
    {
        return Db::query(
            [
                'INSERT INTO "pms" ("from","to","message") VALUES (:id,:to,:message)',
                    [
                        ':id' => $_SESSION['id'],
                        ':to' => $to,
                        ':message' => $message,
                    ],
                ],
            Db::FETCH_ERRSTR
        );
    }

    public function getList()
    {
        if (!($rs = Db::query(
            [
                'SELECT DISTINCT EXTRACT(EPOCH FROM MAX(times)) as lasttime, otherid as "from", to_read
                FROM (
                    (SELECT MAX("time") AS times, "from" as otherid, to_read FROM pms WHERE "to" = :id GROUP BY "from", to_read)
                    UNION
                    (SELECT MAX("time") AS times, "to" as otherid, FALSE AS to_read FROM pms WHERE "from" = :id GROUP BY "to", to_read)
                ) AS tmp GROUP BY otherid, to_read ORDER BY to_read DESC, "lasttime" DESC',
                [
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_STMT
        ))) {
            return false;
        }

        $res = $froms = [];
        $c = 0;
        while (($o = $rs->fetch(PDO::FETCH_OBJ))) {
            if (!in_array($o->from, $froms)) {
                $from = User::getUsername($o->from);
                $res[$c]['from4link_n'] = \NERDZ\Core\Utils::userLink($from);
                $res[$c]['fromid_n'] = $o->from;
                $res[$c]['from_n'] = $from;
                $res[$c]['date_n'] = $this->user->getDate($o->lasttime);
                $res[$c]['time_n'] = $this->user->getTime($o->lasttime);
                $res[$c]['timestamp_n'] = $o->lasttime;
                $res[$c]['toid_n'] = $_SESSION['id'];
                $res[$c]['toread_b'] = $o->to_read;

                $froms[] = $o->from;
                ++$c;
            }
        }

        return $res;
    }

    public function read($fromid, $toid, $time, $pmid)
    {
        $ret = [];

        if (
            !is_numeric($fromid) || !is_numeric($toid) || !is_numeric($pmid) || !in_array($_SESSION['id'], [$fromid, $toid]) ||
            !($res = Db::query(['SELECT "message","to_read" FROM "pms" WHERE "from" = :from AND "to" = :to AND "pmid" = :pmid', [':from' => $fromid, ':to' => $toid, ':pmid' => $pmid]], Db::FETCH_STMT))
        ) {
            return false;
        }

        if (($o = $res->fetch(PDO::FETCH_OBJ))) {
            $from = User::getUsername($fromid);
            $ret['from4link_n'] = \NERDZ\Core\Utils::userLink($from);
            $ret['from_n'] = $from;
            $ret['date_n'] = $this->user->getDate($time);
            $ret['time_n'] = $this->user->getTime($time);
            $ret['fromid_n'] = $fromid;
            $ret['toid_n'] = $toid;
            $ret['message_n'] = parent::render($o->message);
            $ret['read_b'] = $o->to_read;
            $ret['pmid_n'] = $pmid;
            $ret['timestamp_n'] = $time;
            $ret['thumbs_n'] = $this->getThumbs($pmid);
            $ret['uthumb_n'] = $this->getUserThumb($pmid);
            $ret['reactions_n'] = new Reactions($this->user)->bar((int) $pmid, Reactions::PM);
        }

        return $ret;
    }

    /** Whether the logged user sent or received the message $pmid. */
    public function isMine(int $pmid): bool
    {
        return $this->user->isLogged() && (bool) Db::query(
            ['SELECT "pmid" FROM "pms" WHERE "pmid" = :pmid AND :me IN ("from", "to")', [':pmid' => $pmid, ':me' => (int) $_SESSION['id']]],
            Db::FETCH_OBJ
        );
    }

    // the votes of a message (pm_thumbs), for its two users: $project is of the other messages

    public function getThumbs($pmid, $project = false)
    {
        return Db::query(
            ['SELECT COALESCE(SUM("vote"), 0) AS "sum" FROM "pm_thumbs" WHERE "pmid" = :pmid', [':pmid' => (int) $pmid]],
            Db::FETCH_OBJ
        )->sum ?? 0;
    }

    public function getUserThumb($pmid, $project = false)
    {
        return Db::query(
            ['SELECT "vote" FROM "pm_thumbs" WHERE "pmid" = :pmid AND "from" = :me', [':pmid' => (int) $pmid, ':me' => (int) $_SESSION['id']]],
            Db::FETCH_OBJ
        )->vote ?? 0;
    }

    // the trigger refuses who is not in the conversation; a vote of 0 takes the vote back
    public function setThumbs($pmid, $vote, $project = false)
    {
        return Db::query(
            [
                'INSERT INTO "pm_thumbs" ("pmid", "from", "vote") VALUES (:pmid, :me, :vote)',
                [':pmid' => (int) $pmid, ':me' => (int) $_SESSION['id'], ':vote' => (int) $vote <=> 0],
            ],
            Db::FETCH_ERRSTR
        );
    }

    public function deleteConversation($from, $to)
    {
        return is_numeric($from) && is_numeric($to) && in_array($_SESSION['id'], [$from, $to]) &&
            Db::NO_ERRNO == Db::query(
                [
                    'DELETE FROM "pms" WHERE ("from" = :from AND "to" = :to) OR ("from" = :to AND "to" = :from)',
                        [
                            ':from' => $from,
                            ':to' => $to,
                        ],
                    ],
                Db::FETCH_ERRNO
            );
    }

    public function readConversation($from, $to, $afterPmId = null, $num = null, $start = 0)
    {
        $ret = [];

        if (!is_numeric($from) || !is_numeric($to) || (is_numeric($num) && is_numeric($start) && ($start < 0 || $start > 200 || $num < 0 || $num > 10))) {
            return $ret;
        }
        $__enableLimit = is_numeric($num) && is_numeric($start);

        $query = $__enableLimit ?
            'SELECT q.from, q.to, q.time, q.pmid FROM (SELECT "from", "to", EXTRACT(EPOCH FROM "time") AS time, "pmid" FROM "pms" WHERE (("from" = ? AND "to" = ?) OR ("from" = ? AND "to" = ?)) ORDER BY "pmid" DESC LIMIT ? OFFSET ?) AS q ORDER BY q.pmid ASC' :
            'SELECT "from", "to", EXTRACT(EPOCH FROM "time") AS time, "pmid" FROM "pms" WHERE '.($afterPmId ? '"pmid" > ? AND ' : '').' (("from" = ? AND "to" = ?) OR ("from" = ? AND "to" = ?)) ORDER BY "pmid" ASC';
        if (!($res = Db::query([$query, ($__enableLimit ? [$from, $to, $to, $from, $num, $start * $num] : ($afterPmId ? [$afterPmId, $from, $to, $to, $from] : [$from, $to, $to, $from]))], Db::FETCH_STMT))) {
            return $ret;
        }

        $ret = $res->fetchAll(PDO::FETCH_FUNC, $this->read(...));

        //se l'ultimo l'ho inviato io, mostro il nuovo commento se non ne sono stati aggiunti di nuovi dall'altro prima
        if ($afterPmId && empty($ret)) {
            if (!($res = Db::query(
                ['SELECT "from","to",EXTRACT(EPOCH FROM "time") AS time,"pmid" FROM "pms" WHERE "pmid" = ? AND (("from" = ? AND "to" = ?) OR ("from" = ? AND "to" = ?)) ORDER BY "pmid" ASC', [$afterPmId, $from, $to, $to, $from],
            ],
                Db::FETCH_STMT
            ))) {
                return $ret;
            }
            $ret = $res->fetchAll(PDO::FETCH_FUNC, $this->read(...));
        }

        Db::query(
            [
                'UPDATE "pms" SET "to_read" = FALSE WHERE "from" = :from AND "to" = :id',
                [
                    ':from' => $from,
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::NO_RETURN
        );

        return $ret;
    }

    public function count($from, $to)
    {
        // only one of the two may know how many messages they have
        if (!is_numeric($from) || !is_numeric($to) || !in_array($_SESSION['id'] ?? null, [$from, $to]) || !($res = Db::query(
            [
                'SELECT COUNT("pmid") AS pc FROM "pms" WHERE (("from" = :from AND "to" = :to) OR ("from" = :to AND "to" = :from))',
                    [
                        ':from' => $from,
                        ':to' => $to,
                    ],
                ],
            Db::FETCH_OBJ
        ))) {
            return 0;
        }

        return $res->pc;
    }

    public function getLastMessageForConversation($otherId)
    {
        $ret = false;

        if (is_numeric($otherId)) {
            $res = Db::query(
                [
                    'WITH thisconv AS (SELECT "from",time,message,to_read FROM pms WHERE("from" = :me AND "to" = :other) OR  ("from" = :other AND  "to" = :me)) SELECT "from" as last_sender,message,to_read FROM thisconv WHERE time = (SELECT MAX(time) FROM thisconv)',
                        [
                            ':me' => $_SESSION['id'],
                            ':other' => $otherId,
                        ],
                    ],
                Db::FETCH_OBJ
            );

            if (isset($res->message)) {
                $ret = $res;
            }
        }

        return $ret;
    }
}
