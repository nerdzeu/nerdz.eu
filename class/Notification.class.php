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

require_once $_SERVER['DOCUMENT_ROOT'].'/class/Autoload.class.php';

class Notification
{
    private $user;

    public const USER_COMMENT = 'profile_comments';
    public const USER_POST = 'new_post_on_profile';
    public const USER_FOLLOW = 'new_follower';
    public const USER_MENTION = 'new_mention_on_profile_post';

    public const PROJECT_COMMENT = 'project_comments';
    public const PROJECT_POST = 'news_project';
    public const PROJECT_FOLLOW = 'new_project_follower';
    public const PROJECT_MEMBER = 'new_project_member';
    public const PROJECT_OWNER = 'you_are_the_new_project_owner';
    public const PROJECT_MENTION = 'new_mention_on_project_post';

    // reactions to the user's posts, comments (with a hcid) and private messages, and their
    // votes, when they become a multiple of 5 (nerdz-api, 014_reaction_notifications.sql)
    public const USER_REACTION = 'reaction_on_profile';
    public const PROJECT_REACTION = 'reaction_on_project';
    public const PM_REACTION = 'reaction_on_pm';
    public const USER_VOTES = 'votes_on_profile';
    public const PROJECT_VOTES = 'votes_on_project';

    public const PREVIEW_LENGTH = 140;

    // how many read notifications the history shows
    public const STORY_LENGTH = 30;

    // the names of the notification types in the API and in notification_history
    public const API_TYPES = [
        self::USER_COMMENT => 'user_comment',
        self::USER_POST => 'user_post',
        self::USER_FOLLOW => 'follower',
        self::USER_MENTION => 'user_mention',
        self::PROJECT_COMMENT => 'project_comment',
        self::PROJECT_POST => 'project_post',
        self::PROJECT_FOLLOW => 'project_follower',
        self::PROJECT_MEMBER => 'project_member',
        self::PROJECT_OWNER => 'project_owner',
        self::PROJECT_MENTION => 'project_mention',
        self::USER_REACTION => 'user_reaction',
        self::PROJECT_REACTION => 'project_reaction',
        self::PM_REACTION => 'pm_reaction',
        self::USER_VOTES => 'user_votes',
        self::PROJECT_VOTES => 'project_votes',
    ];

    // the notifications about a message of the user: message_notifications in the database
    public const MESSAGE_TYPES = [
        self::USER_REACTION, self::PROJECT_REACTION, self::PM_REACTION, self::USER_VOTES, self::PROJECT_VOTES,
    ];

    // the notifications about a post
    public const POST_TYPES = [
        self::USER_COMMENT, self::USER_POST, self::USER_MENTION,
        self::PROJECT_COMMENT, self::PROJECT_POST, self::PROJECT_MENTION,
        self::USER_REACTION, self::PROJECT_REACTION, self::USER_VOTES, self::PROJECT_VOTES,
    ];

    public function __construct(private $rag = true)
    {
        $this->user = new User();
    }

    public function countPms()
    {
        if (!($o = Db::query(
            [
                'SELECT COUNT(DISTINCT "from") as cc FROM ( 
                    SELECT "from" FROM "pms" WHERE "to" = :id AND "to_read" = TRUE
                ) AS tmp1',
                [
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return 0;
        }

        return $o->cc;
    }

    /**
     * The newest unread private message of each sender, newest first: at most $limit,
     * one for each sender countPms() counts. Each has pmid, from (the id), username,
     * preview (as preview() makes it) and time (a UNIX timestamp).
     */
    public function latestPms($limit = 3)
    {
        if (!isset($_SESSION['id'])) {
            return [];
        }
        $stmt = Db::query(
            [
                'SELECT * FROM (
                    SELECT DISTINCT ON ("from") "pmid", "from", "message", EXTRACT(EPOCH FROM "time") AS time
                    FROM "pms" WHERE "to" = :id AND "to_read" = TRUE
                    ORDER BY "from", "pmid" DESC
                ) AS last ORDER BY "pmid" DESC LIMIT :limit',
                [
                    ':id' => $_SESSION['id'],
                    ':limit' => max(1, intval($limit)),
                ],
            ],
            Db::FETCH_STMT
        );
        $ret = [];
        while ($stmt && ($o = $stmt->fetch(PDO::FETCH_OBJ))) {
            $ret[] = [
                'pmid' => $o->pmid,
                'from' => $o->from,
                'username' => User::getUsername($o->from),
                'preview' => static::preview($o->message),
                'time' => $o->time,
            ];
        }

        return $ret;
    }

    public function count($what = null, $rag = null)
    {
        $c = -1;
        $this->rag = $rag;

        if (empty($what)) {
            $what = 'all';
        }

        $c = match (trim(strtolower($what))) {
            'users' => $this->countUserComments(),
            'posts' => $this->countUserPosts(),
            'projects' => $this->countProjectComments(),
            'projects_posts' => $this->countProjectPosts(),
            'follow' => $this->countFollow(),
            'projects_follow' => $this->countProjectFollow(),
            'projects_members' => $this->countProjectMember(),
            'projects_owner' => $this->countProjectOwner(),
            'mentions' => $this->countMentions(),
            'messages' => $this->countMessages(),
            'all' => $this->countUserComments()   +
                $this->countUserPosts()       +
                $this->countProjectComments() +
                $this->countProjectPosts()    +
                $this->countFollow()          +
                $this->countProjectFollow()   +
                $this->countProjectMember()   +
                $this->countProjectOwner()    +
                $this->countMentions()        +
                $this->countMessages(),
            default => $c,
        };

        return $c;
    }

    private function countUserComments()
    {
        $q = $this->rag
            ? 'SELECT COUNT("hpid") AS cc FROM (SELECT DISTINCT "hpid" FROM "comments_notify" WHERE "to" = :id AND to_notify = TRUE GROUP BY "hpid") AS c'
            : 'SELECT COUNT("to") AS cc FROM "comments_notify" WHERE "to" = :id AND to_notify = TRUE';

        if (!($o = Db::query(
            [
                $q,
                [
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return 0;
        }

        return $o->cc;
    }

    private function countUserPosts()
    {
        if (!($o = Db::query(
            [
                'SELECT COUNT("hpid") AS cc FROM "posts_notify" WHERE "to" = :id AND to_notify = TRUE',
                    [
                        ':id' => $_SESSION['id'],
                    ],
                ],
            Db::FETCH_OBJ
        ))) {
            return 0;
        }

        return $o->cc;
    }

    private function countProjectComments()
    {
        $q = $this->rag
            ? 'SELECT COUNT("hpid") AS cc FROM (SELECT DISTINCT "hpid" FROM groups_comments_notify WHERE "to" = :id AND to_notify = TRUE GROUP BY "hpid") AS c'
            : 'SELECT COUNT("to") AS cc FROM "groups_comments_notify" WHERE "to" = :id AND to_notify = TRUE';

        if (!($o = Db::query(
            [
                $q,
                [
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return 0;
        }

        return $o->cc;
    }

    private function countProjectPosts()
    {
        if (!($o = Db::query(
            [
                'SELECT COUNT("from") AS cc FROM "groups_notify" WHERE "to" = :id AND to_notify = TRUE',
                    [
                        ':id' => $_SESSION['id'],
                    ],
                ],
            Db::FETCH_OBJ
        ))) {
            return 0;
        }

        return $o->cc;
    }

    private function countFollow()
    {
        if (!($o = Db::query(
            [
                'SELECT COUNT("to") AS cc FROM "followers" WHERE "to" = :id AND "to_notify" = TRUE',
                    [
                        ':id' => $_SESSION['id'],
                    ],
                ],
            Db::FETCH_OBJ
        ))) {
            return 0;
        }

        return $o->cc;
    }

    private function countProjectFollow()
    {
        if (!($o = Db::query(
            [
                'SELECT COUNT("to") AS cc FROM "groups_followers" WHERE "to" IN (
                    SELECT "to" FROM "groups_owners" WHERE "from" = :id
                ) AND "to_notify" = TRUE',
                [
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return 0;
        }

        return $o->cc;
    }

    private function countProjectMember()
    {
        if (!($o = Db::query(
            [
                'SELECT COUNT("to") AS cc FROM "groups_members" WHERE "from" = :id AND "to_notify" = TRUE',
                [
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return 0;
        }

        return $o->cc;
    }

    private function countProjectOwner()
    {
        if (!($o = Db::query(
            [
                'SELECT COUNT("to") AS cc FROM "groups_owners" WHERE "from" = :id AND "to_notify" = TRUE',
                [
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return 0;
        }

        return $o->cc;
    }

    private function countMentions()
    {
        if (!($o = Db::query(
            [
                'SELECT COUNT("to") AS cc FROM "mentions" WHERE "to" = :id AND "to_notify" = TRUE',
                [
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return 0;
        }

        return $o->cc;
    }

    // the reactions and the votes
    private function countMessages()
    {
        if (!($o = Db::query(
            [
                'SELECT COUNT(*) AS cc FROM "message_notify" WHERE "to" = :id AND "to_notify" = TRUE',
                [
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return 0;
        }

        return $o->cc;
    }

    /**
     * The unread notifications. With $del (only for 'all') they are marked read too, and go to
     * the history.
     */
    public function show($what = null, $del = true)
    {
        $ret = [];
        $what = empty($what) ? 'all' : trim(strtolower($what));

        switch ($what) {
            case 'users':
                $ret = $this->getUserComments();
                break;
            case 'posts':
                $ret = $this->getUserPosts();
                break;
            case 'projects':
                $ret = $this->getProjectComments();
                break;
            case 'projects_posts':
                $ret = $this->getProjectPosts();
                break;
            case 'follow':
                $ret = $this->getUserFollowers();
                break;
            case 'projects_follow':
                $ret = $this->getProjectFollowers();
                break;
            case 'projects_member':
                $ret = $this->getProjectMember();
                break;
            case 'projects_owner':
                $ret = $this->getProjectOwner();
                break;
            case 'mentions':
                $ret = $this->getMentions();
                break;
            case 'messages':
                $ret = $this->getMessages();
                break;
            case 'all':
                $ret = array_merge(
                    $this->getUserComments(),
                    $this->getUserPosts(),
                    $this->getProjectComments(),
                    $this->getProjectPosts(),
                    $this->getUserFollowers(),
                    $this->getProjectFollowers(),
                    $this->getProjectMember(),
                    $this->getProjectOwner(),
                    $this->getMentions(),
                    $this->getMessages()
                );
                break;
        }
        usort($ret, self::echoSort(...));

        if ($del && $what == 'all') {
            $this->markAllRead();
        }

        return $ret;
    }

    private function isProject($type)
    {
        return str_contains($type, 'project');
    }

    private function get($params, $type)
    {
        extract($params);
        $post = !empty($post) ? $post : false;
        $row = !empty($row) ? $row : false;

        $ret = [];
        if (!$row) {
            return $ret;
        }

        $ret['fromid_n'] = $row->from;
        $ret['from_n'] = User::getUsername($row->from);
        $ret['from4link_n'] = Utils::userLink($ret['from_n']);
        $ret['type_n'] = $type;

        if ($post) {
            $ret['hpid_n'] = $row->hpid;
            $ret['pid_n'] = $post->pid;
            if ($this->isProject($type)) {
                $ret['to_n'] = Project::getName($post->to);
                $ret['to4link_n'] = Utils::projectLink($ret['to_n']).$ret['pid_n'];
            } else {
                $ret['to_n'] = User::getUsername($post->to);
                $ret['to4link_n'] = Utils::userLink($ret['to_n']).$ret['pid_n'];
            }
        } else { // followers - members
            $ret['toid_n'] = $row->to;
            if ($this->isProject($type)) {
                $ret['to_n'] = Project::getName($row->to);
                $ret['to4link_n'] = Utils::projectLink($ret['to_n']);
            } else {
                $ret['to_n'] = User::getUsername($row->to);
                $ret['to4link_n'] = Utils::userLink($ret['to_n']);
            }
        }

        $ret['preview_n'] = $row->preview ?? '';
        if (isset($row->previewfrom)) {
            $ret['previewfrom_n'] = $row->previewfrom;
        }
        $ret['date_n'] = $this->user->getDate($row->time);
        $ret['time_n'] = $this->user->getTime($row->time);
        $ret['timestamp_n'] = $row->time;

        return $ret;
    }

    private function getUserComments()
    {
        $ret = [];
        $i = 0;
        $result = Db::query(
            [
                'SELECT "from","to", "hpid", EXTRACT(EPOCH FROM "time") AS time
                FROM "comments_notify" n WHERE n."to" = :id AND to_notify = TRUE'.(
                    $this->rag
                    ? ' AND n.time = (SELECT MAX("time") FROM "comments_notify" WHERE hpid = n.hpid AND "to" = n."to" AND to_notify = TRUE)'
                    : ''
                ),
                [
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_STMT
        );

        while (($o = $result->fetch(PDO::FETCH_OBJ)) && ($p = Db::query(
            [
                'SELECT "from","to","pid" FROM "posts" WHERE "hpid" = :hpid',
                [
                    ':hpid' => $o->hpid,
                ],
            ],
            Db::FETCH_OBJ
        ))
        ) {
            [$o->preview, $o->previewfrom] = $this->commentPreview('comments', $o->hpid);
            $ret[$i++] = $this->get(
                [
                    'row' => $o,
                    'post' => $p,
                ],
                static::USER_COMMENT
            );
        }


        return $ret;
    }

    private function getUserPosts()
    {
        $ret = [];
        $i = 0;
        $result = Db::query(
            [
                'SELECT p."pid",n."hpid", n."from", n."to", p."message" AS preview, EXTRACT(EPOCH FROM n."time") AS time
                FROM "posts_notify" n JOIN "posts" p
                ON p.hpid = n.hpid WHERE n."to" = :id AND to_notify = TRUE',
                [
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_STMT
        );

        $to = User::getUsername($_SESSION['id']);

        while (($o = $result->fetch(PDO::FETCH_OBJ)) && (
            $p = Db::query(
                [
                'SELECT "from","to","pid" FROM "posts" WHERE "hpid" = :hpid',
                [
                    ':hpid' => $o->hpid,
                ],
            ],
                Db::FETCH_OBJ
            )
        )) {
            $o->preview = static::preview($o->preview);
            $ret[$i++] = $this->get(
                [
                    'row' => $o,
                    'post' => $p,
                ],
                static::USER_POST
            );
        }


        return $ret;
    }

    private function getProjectComments()
    {
        $ret = [];
        $i = 0;
        $result = Db::query(
            [
                'SELECT "from", "to", "hpid",EXTRACT(EPOCH FROM "time") AS time
                FROM "groups_comments_notify" n WHERE n."to" = :id AND to_notify = TRUE'.(
                    $this->rag
                    ? ' AND n.time = (SELECT MAX("time") FROM "groups_comments_notify" WHERE hpid = n.hpid AND "to" = n."to"  AND to_notify = TRUE)'
                    : ''
                ),
                [
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_STMT
        );

        while (($o = $result->fetch(PDO::FETCH_OBJ)) && ($p = Db::query(
            [
                'SELECT "from","to","pid" FROM "groups_posts" WHERE "hpid" = :hpid',
                [
                    ':hpid' => $o->hpid,
                ],
            ],
            Db::FETCH_OBJ
        ))
        ) {
            [$o->preview, $o->previewfrom] = $this->commentPreview('groups_comments', $o->hpid);
            $ret[$i++] = $this->get(
                [
                    'row' => $o,
                    'post' => $p,
                ],
                static::PROJECT_COMMENT
            );
        }


        return $ret;
    }

    private function getProjectPosts()
    {
        $ret = [];
        $i = 0;
        $result = Db::query(
            [
                'SELECT p."pid",n."hpid", n."from", n."to", p."message" AS preview, EXTRACT(EPOCH FROM n."time") AS time
                FROM "groups_notify" n JOIN "groups_posts" p
                ON p.hpid = n.hpid WHERE n."to" = :id AND to_notify = TRUE',
                [
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_STMT
        );

        while (($o = $result->fetch(PDO::FETCH_OBJ)) && (
            $p = Db::query(
                [
                'SELECT "from","to","pid" FROM "groups_posts" WHERE "hpid" = :hpid',
                [
                    ':hpid' => $o->hpid,
                ],
            ],
                Db::FETCH_OBJ
            )
        )) {
            $o->preview = static::preview($o->preview);
            $ret[$i++] = $this->get(
                [
                    'row' => $o,
                    'post' => $p,
                ],
                static::PROJECT_POST
            );
        }


        return $ret;
    }

    private function getUserFollowers()
    {
        $ret = [];
        $i = 0;
        $result = Db::query(
            [
                'SELECT "from", "to", EXTRACT(EPOCH FROM "time") AS time FROM "followers" WHERE "to" = :id AND "to_notify" = TRUE',
                    [
                        ':id' => $_SESSION['id'],
                    ],
                ],
            Db::FETCH_STMT
        );

        while (($o = $result->fetch(PDO::FETCH_OBJ))) {
            $ret[$i++] = $this->get(
                [
                    'row' => $o,
                ],
                static::USER_FOLLOW
            );
        }


        return $ret;
    }

    private function getProjectFollowers()
    {
        $ret = [];
        $i = 0;
        $result = Db::query(
            [
                'SELECT "from", "to", EXTRACT(EPOCH FROM "time") AS time FROM "groups_followers" WHERE "to" IN (
                    SELECT "to" FROM "groups_owners" WHERE "from" = :id
                ) AND "to_notify" = TRUE',
                [
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_STMT
        );

        while (($o = $result->fetch(PDO::FETCH_OBJ))) {
            $ret[$i++] = $this->get(
                [
                    'row' => $o,
                ],
                static::PROJECT_FOLLOW
            );
        }


        return $ret;
    }

    private function getProjectMember()
    {
        $ret = [];
        $i = 0;
        $result = Db::query(
            [
                'SELECT "from", "to", EXTRACT(EPOCH FROM "time") AS time FROM "groups_members" WHERE "from" = :id AND "to_notify" = TRUE',
                [
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_STMT
        );

        while (($o = $result->fetch(PDO::FETCH_OBJ))) {
            $ret[$i++] = $this->get(
                [
                    'row' => $o,
                ],
                static::PROJECT_MEMBER
            );
        }


        return $ret;
    }

    private function getProjectOwner()
    {
        $ret = [];
        $i = 0;
        $result = Db::query(
            [
                'SELECT "from", "to", EXTRACT(EPOCH FROM "time") AS time FROM "groups_owners" WHERE "from" = :id AND "to_notify" = TRUE',
                [
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_STMT
        );

        while (($o = $result->fetch(PDO::FETCH_OBJ))) {
            $ret[$i++] = $this->get(
                [
                    'row' => $o,
                ],
                static::PROJECT_OWNER
            );
        }


        return $ret;
    }

    private function getMentions()
    {
        $ret = [];
        $i = 0;
        $result = Db::query(
            [
                'SELECT "from", "to", "g_hpid", "u_hpid", EXTRACT(EPOCH FROM "time") AS time FROM "mentions" WHERE "to" = :id AND "to_notify" = TRUE',
                [
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_STMT
        );

        while ($o = $result->fetch(PDO::FETCH_OBJ)) {
            if (empty($o->g_hpid)) {
                $table = 'posts';
                $field = 'u_hpid';
                $type = static::USER_MENTION;
            } else {
                $table = 'groups_posts';
                $field = 'g_hpid';
                $type = static::PROJECT_MENTION;
            }

            if (($p = Db::query(
                [
                    'SELECT "from","to","pid","message" FROM "'.$table.'" WHERE "hpid" = :hpid',
                    [
                        ':hpid' => $o->$field,
                    ],
                ],
                Db::FETCH_OBJ
            ))) {
                $o->hpid = $o->$field;
                $o->preview = $this->mentionPreview($table, $o, $p);

                $ret[$i++] = $this->get(
                    [
                        'row' => $o,
                        'post' => $p,
                    ],
                    $type
                );
            }
        }


        return $ret;
    }

    private function getMessages()
    {
        $result = Db::query(
            [
                'SELECT "type", "from", "board", "pid", "hpid", "hcid", "pmid", "votes", EXTRACT(EPOCH FROM "time") AS time
                FROM "message_notifications" WHERE "to" = :id AND "to_notify" = TRUE',
                [
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_STMT
        );
        $ret = [];
        while ($result && ($o = $result->fetch(PDO::FETCH_OBJ))) {
            $type = array_search($o->type, static::API_TYPES, true);
            if ($type !== false && ($item = $this->messageItem($type, $o))) {
                $ret[] = $item;
            }
        }

        return $ret;
    }

    /**
     * A reaction to a message of the user, or its votes: $o has the columns of
     * message_notifications. Null when the message no longer exists. Besides what get() returns:
     * - text_n: what happened. After from_n for the reactions, alone for the votes (from_n is '');
     * - link_n: where it leads, without the / before; for the votes, the page shows who voted;
     * - hcid_n, pmid_n, votes_n, when there are.
     */
    // phpcs:ignore Generic.Metrics.CyclomaticComplexity
    private function messageItem($type, $o)
    {
        $project = $this->isProject($type);
        [$table, $key, $id, $what] = match (true) {
            $type == static::PM_REACTION => ['pms', 'pmid', $o->pmid, 'PM'],
            !empty($o->hcid) => [$project ? 'groups_comments' : 'comments', 'hcid', $o->hcid, 'COMMENT'],
            default => [$project ? 'groups_posts' : 'posts', 'hpid', $o->hpid, 'POST'],
        };
        if (!($m = Db::query(['SELECT "message" FROM "'.$table.'" WHERE "'.$key.'" = :id', [':id' => $id]], Db::FETCH_OBJ))) {
            return null;
        }
        $votes = $type == static::USER_VOTES || $type == static::PROJECT_VOTES;
        $from = $votes ? '' : User::getUsername($o->from);
        $ret = [
            'fromid_n' => $votes ? 0 : $o->from,
            'from_n' => $from,
            'from4link_n' => $votes ? '' : Utils::userLink($from),
            'type_n' => $type,
            'text_n' => $votes ? sprintf($this->user->lang('VOTES_ON_YOUR_'.$what), $o->votes) : $this->user->lang('REACTED_TO_YOUR_'.$what),
            'preview_n' => static::preview($m->message),
            'date_n' => $this->user->getDate($o->time),
            'time_n' => $this->user->getTime($o->time),
            'timestamp_n' => $o->time,
        ];
        if ($type == static::PM_REACTION) {
            return $ret + ['pmid_n' => $o->pmid, 'to_n' => $from, 'to4link_n' => Utils::pmLink($from), 'link_n' => Utils::pmLink($from)];
        }
        $ret['hpid_n'] = $o->hpid;
        $ret['pid_n'] = $o->pid;
        $ret['to_n'] = $project ? Project::getName($o->board) : User::getUsername($o->board);
        $ret['to4link_n'] = ($project ? Utils::projectLink($ret['to_n']) : Utils::userLink($ret['to_n'])).$o->pid;
        $ret['link_n'] = $ret['to4link_n'];
        if ($votes) {
            $ret['votes_n'] = $o->votes;
            $ret['link_n'] .= '?votes='.($o->hcid ? 'c'.$o->hcid : 'post');
        }
        if ($o->hcid) {
            $ret['hcid_n'] = $o->hcid;
            $ret['link_n'] .= '#c'.$o->hcid;
        }

        return $ret;
    }

    /**
     * Plain text of a message for the notification list: no markup, quotes, spoilers or embeds,
     * at most PREVIEW_LENGTH characters. $message is Markdown, stored as written; the result is
     * escaped for HTML.
     */
    public static function preview($message)
    {
        $text = (string) $message;
        // spoilers must stay hidden, innermost first; quotes repeat someone else (the comments
        // quoted, that Markdown::plain drops, and the > lines)
        $i = 0;
        do {
            $text = (string) preg_replace('#^\[spoiler(?:=[^\n]*)?\][ \t]*\n(?:(?!^\[spoiler).)*?^\[/spoiler\][ \t]*$#msi', ' ', $text, -1, $n);
        } while ($n > 0 && ++$i < 11);
        $text = (string) preg_replace('#^ {0,3}>.*$#m', '', $text);
        $text = Markdown::plain($text);
        if (mb_strlen($text, 'UTF-8') > static::PREVIEW_LENGTH) {
            $text = rtrim(mb_substr($text, 0, static::PREVIEW_LENGTH - 1, 'UTF-8')).'…';
        }

        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }

    // The newest comment on the post that is neither the user's nor of who is in their blacklist,
    // and its author's name. The notification row keeps the first comment's author until it is read:
    // the newest one says more.
    private function commentPreview($table, $hpid)
    {
        $c = Db::query(
            [
                'SELECT "message", "from" FROM "'.$table.'" WHERE "hpid" = :hpid AND "from" <> :me
                AND "from" NOT IN (SELECT "to" FROM "blacklist" WHERE "from" = :me) ORDER BY "hcid" DESC LIMIT 1',
                [
                    ':hpid' => $hpid,
                    ':me' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_OBJ
        );

        return $c ? [static::preview($c->message), User::getUsername($c->from)] : ['', ''];
    }

    // a mention comes from the post or from one of its comments: the newest one that names the user
    private function mentionPreview($table, $mention, $post)
    {
        // the names are stored escaped, the messages as written: L'Altissimo is L&#039;Altissimo there
        $me = '[user]'.html_entity_decode((string) User::getUsername($_SESSION['id']), ENT_QUOTES, 'UTF-8').'[/user]';
        $c = Db::query(
            [
                'SELECT "message" FROM "'.($table == 'posts' ? 'comments' : 'groups_comments').'"
                WHERE "hpid" = :hpid AND "from" = :from AND POSITION(LOWER(:me) IN LOWER("message")) > 0
                ORDER BY "hcid" DESC LIMIT 1',
                [
                    ':hpid' => $mention->hpid,
                    ':from' => $mention->from,
                    ':me' => $me,
                ],
            ],
            Db::FETCH_OBJ
        );
        if ($c) {
            return static::preview($c->message);
        }

        return $post->from == $mention->from ? static::preview($post->message) : '';
    }

    /**
     * Mark one notification as read. $type is one of the type_n values of show();
     * $hpid identifies the post of the post kinds, $to the project (or user) of the others,
     * $from the follower, or who reacted to the private messages. A post's notifications are read all together: they lead to the same page.
     *
     * The notifications are marked read by the database functions of the API's migration
     * 003_notification_history.sql, which the API calls too: they copy what is read into
     * notification_history, the history both show.
     */
    public function markRead($type, $hpid = 0, $from = 0, $to = 0)
    {
        if (!$this->user->isLogged() || !isset(static::API_TYPES[$type])) {
            return false;
        }
        $me = $_SESSION['id'];
        $hpid = intval($hpid);

        if (in_array($type, static::POST_TYPES, true)) {
            if (!$hpid) {
                return false;
            }
            $q = ['SELECT notifications_read_post(:me, :hpid, :project)', [':me' => $me, ':hpid' => $hpid, ':project' => $this->isProject($type) ? 'true' : 'false']];
        } else {
            $q = ['SELECT notifications_read_one(:me, :type, :from, :to)', [':me' => $me, ':type' => static::API_TYPES[$type], ':from' => intval($from), ':to' => intval($to)]];
        }

        return Db::NO_ERRNO == Db::query($q, Db::FETCH_ERRNO);
    }

    // Mark every notification as read, keeping them in the history.
    public function markAllRead()
    {
        if (!$this->user->isLogged()) {
            return false;
        }

        return Db::NO_ERRNO == Db::query(['SELECT notifications_read_all(:me)', [':me' => $_SESSION['id']]], Db::FETCH_ERRNO);
    }

    // The comment notifications of a post are read: its comments were shown.
    public static function markCommentsRead($hpid, $project)
    {
        if (!isset($_SESSION['id'])) {
            return false;
        }

        return Db::NO_ERRNO == Db::query(
            [
                'SELECT notifications_read_comments(:me, :hpid, :project)',
                [':me' => $_SESSION['id'], ':hpid' => intval($hpid), ':project' => $project ? 'true' : 'false'],
            ],
            Db::FETCH_ERRNO
        );
    }

    /**
     * The notifications read, newest first, built like the unread ones of show(): the
     * comments on a post are one notification. At most STORY_LENGTH.
     */
    public function story()
    {
        if (!$this->user->isLogged()) {
            return [];
        }
        $me = $_SESSION['id'];
        $result = Db::query(
            [
                'SELECT "type", "from", "board", "hpid", "hcid", "pmid", "votes", EXTRACT(EPOCH FROM "time") AS time
                FROM "notification_history" WHERE "to" = :me ORDER BY "time" DESC, "id" DESC LIMIT 200',
                [':me' => $me],
            ],
            Db::FETCH_STMT
        );
        if (!$result) {
            return [];
        }

        $ret = [];
        $seen = [];
        while (count($ret) < static::STORY_LENGTH && ($h = $result->fetch(PDO::FETCH_OBJ))) {
            $type = array_search($h->type, static::API_TYPES, true);
            if ($type === false) {
                continue;
            }
            if ($type == static::USER_COMMENT || $type == static::PROJECT_COMMENT) {
                $key = $type.':'.$h->hpid;
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
            }
            if (($item = $this->storyItem($type, $h, $me))) {
                $ret[] = $item;
            }
        }

        return $ret;
    }

    // a notification of the history as get() builds it, or null when its post no longer exists
    private function storyItem($type, $h, $me)
    {
        if ($type == static::PM_REACTION) {
            return $this->messageItem($type, $h);
        }
        $o = new \stdClass();
        $o->time = $h->time;
        if (!in_array($type, static::POST_TYPES, true)) {
            // the membership and the ownership are shown as the user's, as show() does
            $o->from = $type == static::PROJECT_MEMBER || $type == static::PROJECT_OWNER ? $me : $h->from;
            $o->to = $h->board;

            return $this->get(['row' => $o], $type);
        }

        $project = $this->isProject($type);
        $table = $project ? 'groups_posts' : 'posts';
        if (!($p = Db::query(['SELECT "from","to","pid","message" FROM "'.$table.'" WHERE "hpid" = :hpid', [':hpid' => $h->hpid]], Db::FETCH_OBJ))) {
            return null;
        }
        $o->from = $h->from;
        $o->hpid = $h->hpid;
        if (in_array($type, static::MESSAGE_TYPES, true)) {
            $h->pid = $p->pid;

            return $this->messageItem($type, $h);
        }
        if ($type == static::USER_COMMENT || $type == static::PROJECT_COMMENT) {
            [$o->preview, $o->previewfrom] = $this->commentPreview($project ? 'groups_comments' : 'comments', $h->hpid);
        } elseif ($type == static::USER_MENTION || $type == static::PROJECT_MENTION) {
            $o->preview = $this->mentionPreview($table, $o, $p);
        } else {
            $o->preview = static::preview($p->message);
        }

        return $this->get(['row' => $o, 'post' => $p], $type);
    }

    private static function echoSort($a, $b) //callback
    {
        return $a['timestamp_n'] == $b['timestamp_n'] ? 0 : ($a['timestamp_n'] > $b['timestamp_n'] ? -1 : 1);
    }
}
