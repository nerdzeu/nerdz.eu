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

class Messages
{
    // the most comments of a post in the results of a search (addMatchedComments)
    public const MAX_MATCHED_COMMENTS = 5;

    protected $project;
    protected $user;

    public function __construct()
    {
        $this->user = new User();
        $this->project = new Project();
    }

    /**
     * The HTML of a message, from its Markdown.
     *
     * @param string|null $type where getcode.php finds its code blocks: u (post), g (post of
     *                          a project), pc (comment), gc (comment in a project)
     */
    public function render($str, $truncate = false, $type = null, $pid = null, $id = null)
    {
        return Markdown::render(
            (string) $str,
            (bool) $truncate,
            $type !== null && $pid && $id ? ['type' => $type, 'pid' => $pid, 'id' => $id] : null
        );
    }

    public function parseNews($message)
    {
        return str_replace('%%12now is34%%', $this->user->lang('NOW_IS'), $message);
    }

    public static function getMessage($hpid, $project = false)
    {
        $table = ($project ? 'groups_' : '').'posts';

        if (!is_numeric($hpid) || !($o = Db::query(
            [
                'SELECT message FROM "'.$table.'" p WHERE p."hpid" = :hpid',
                [
                    ':hpid' => $hpid,
                ],
            ],
            Db::FETCH_OBJ
        ))
        ) {
            return '';
        }

        return $o->message;
    }

    public static function getTags($hpid, $project = false)
    {
        $field = ($project ? 'g' : 'u').'_hpid';
        if (!is_numeric($hpid) || !(
            $all = Db::query(
                [
                "SELECT tag FROM posts_classification WHERE {$field} = :hpid",
                [
                    ':hpid' => $hpid,
                ],
            ],
                Db::FETCH_OBJ,
                $all = true
            )
        )) {
            return [];
        }

        return $all;
    }

    public function getLatestMessages()
    {
        // no login required
        $query = 'SELECT p.*, EXTRACT(EPOCH FROM p."time") AS time FROM "messages" p ORDER BY p.time DESC LIMIT 10';

        if (!($result = Db::query($query, Db::FETCH_STMT))) {
            return [];
        }

        $c = 0;
        $ret = [];
        while (($row = $result->fetch(PDO::FETCH_OBJ))) {
            $ret[$c] = $this->getPost(
                $row,
                [
                    'inHome' => true,
                    'project' => $row->type === 0,
                    'truncate' => true,
                ]
            );

            $ret[$c]['news_b'] = $row->type === 0
                ? $row->to == Config\PROJECTS_NEWS
                : $row->to == Config\USERS_NEWS;

            ++$c;
        }

        return $ret;
    }

    // phpcs:ignore Generic.Metrics.CyclomaticComplexity
    public function getHome($options)
    {
        if (!$this->user->isLogged()) {
            return [];
        }
        extract($options);
        $limit = !empty($limit) ? Security::limitControl($limit, 20) : 10;
        $lang = !empty($lang) ? $lang : false;
        $hpid = !empty($hpid) ? $hpid : false;
        $search = !empty($search) ? $search : false;
        $project = !empty($project);
        $onlyfollowed = !empty($onlyfollowed);
        $truncate = !empty($truncate);

        $anyone = $lang === '*';
        $search4Lang = false;

        $glue = 'TRUE ';

        if ($onlyfollowed) {
            $glue .= 'AND p.from IN (SELECT :id UNION ALL SELECT "to" FROM "followers" WHERE "from" = :id) ';
        } elseif ($lang && !$anyone) {
            if (!in_array($lang, System::getAvailableLanguages())) {
                // getHome() has already returned for guests
                $lang = $this->user->getLanguage($_SESSION['id']);
            }

            $glue .= ' AND p.lang = :lang ';
            $search4Lang = true;
        }
        if ($search) {
            if (preg_match('/^#[\w]{1,44}$/iu', $search)) {
                return new Search()->topic($search, $limit, $hpid, $project);
            } else {
                // the posts that match, or whose comments match (search_matches, nerdz-api 010_search.sql)
                $glue .= ' AND (p.type, p.hpid) IN (SELECT type, hpid FROM search_matches(:search, :id)) ';
            }
        }

        $blist = '(SELECT * FROM blist)';
        $glue .= "AND p.\"from\" NOT IN {$blist} AND
            CASE p.type
            WHEN 1 THEN  p.\"to\" NOT IN {$blist}
            ELSE ( -- groups conditions
                    TRUE IN (SELECT visible FROM \"groups\" g WHERE g.counter = p.\"to\")
                    OR
                    (:id IN (
                        SELECT \"from\" FROM groups_members gm WHERE gm.\"to\" = p.\"to\"
                        UNION ALL
                        SELECT \"from\" FROM groups_owners go  WHERE go.\"to\" = p.\"to\")
                    )
                 )
            END ";

        if ($hpid) {
            // the kind of the last post: a post of the other kind can have the same id
            $realTable = ($project ? 'groups_' : '').'posts';
            $glue .= 'AND p.time <= (SELECT time FROM '.$realTable.' WHERE hpid = :hpid) AND NOT (p.hpid = :hpid AND p.type = '.($project ? '0' : '1').') ';
        }

        $query = 'with blist as (select "to" from blacklist where "from" = :id) SELECT '.
                ' p.*, EXTRACT(EPOCH FROM p."time") AS time FROM "messages" p WHERE '.
                $glue.
                ' ORDER BY p.time DESC'.
                ' LIMIT '.$limit;

        if (!($result = Db::query(
            [
                $query,
                array_merge(
                    [':id' => $_SESSION['id']],
                    $search4Lang ? [':lang' => $lang] : [],
                    $hpid ? [':hpid' => $hpid] : [],
                    $search ? [':search' => $search] : []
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
            $ret[$c] = $this->getPost(
                $row,
                [
                    'inHome' => true,
                    'project' => $row->type === 0,
                    'truncate' => $truncate,
                ]
            );

            $ret[$c]['news_b'] = $row->type === 0
                ? $row->to == Config\PROJECTS_NEWS
                : $row->to == Config\USERS_NEWS;

            ++$c;
        }

        return $search ? $this->addMatchedComments($ret, $search) : $ret;
    }

    // phpcs:ignore Generic.Metrics.CyclomaticComplexity
    public function getPosts($options = [])
    {
        extract($options);
        $id = !empty($id) ? $id : false;
        $limit = !empty($limit) ? Security::limitControl($limit, 10) : 10;
        $lang = !empty($lang) ? $lang : false;
        $hpid = !empty($hpid) ? $hpid : false;
        $search = !empty($search) ? $search : false;
        $project = !empty($project);
        $truncate = !empty($truncate);

        $anyone = $lang === '*';
        $search4Lang = false;

        $table = ($project ? 'groups_' : '').'posts';

        $glue = $id ? ' p."to" = :id ' : 'TRUE';

        if ($lang && !$anyone) {
            $languages = array_merge(System::getAvailableLanguages(), (array) '*');
            if (!in_array($lang, $languages)) {
                $lang = $this->user->isLogged() ? $this->user->getLanguage($_SESSION['id']) : 'en';
            }

            $glue .= ' AND p.lang = :lang ';
            $search4Lang = true;
        }

        $join = '';

        if ($search) {
            if (preg_match('/^#[\w]{1,44}$/iu', $search)) {
                return new Search()->topic($search, $limit, $hpid, $project, $id);
            } else {
                // the posts that match, or whose comments match (search_matches, nerdz-api 010_search.sql)
                $glue .= ' AND p.hpid IN (SELECT hpid FROM search_matches(:search, :me) WHERE type = '.($project ? '0' : '1').') ';
            }
        }

        $blist = '(select * from blist)';

        $glue .= " AND p.\"from\" NOT IN {$blist}";
        if (!$project) {
            $glue .= " AND p.\"to\" NOT IN {$blist}";
        }

        $glue .= $hpid ? ' AND p.hpid < :hpid ' : '';

        // a private profile or project is only for logged users
        if (!$this->user->isLogged()) {
            $glue .= ' AND p."to" NOT IN (SELECT counter FROM "'.($project ? 'groups' : 'users').'" WHERE private IS TRUE) ';
        }

        if ($project) {
            $join .= ' INNER JOIN "groups" g ON p.to = g.counter
                INNER JOIN "users" u ON p."from" = u.counter
                INNER JOIN "groups_owners" gu ON gu."to" = p.to';
            $glue .= ' AND (g."visible" IS TRUE ';

            if ($this->user->isLogged()) {
                $glue .= ' OR (:me IN (
                    SELECT "from" FROM groups_members gm WHERE gm."to" = p."to"
                )) OR :me = gu.from';
            }
            $glue .= ') ';
        }

        $query = 'with blist as (select "to" from blacklist where "from" = :me) SELECT p.*, EXTRACT(EPOCH FROM p."time") AS time FROM "'.
                $table.'" p '.$join.' WHERE '.
                $glue.
                ' ORDER BY p.time DESC'.
                ' LIMIT '.$limit;

        if (!($result = Db::query(
            [
                $query,
                array_merge(
                    [':me' => $this->user->isLogged() ? $_SESSION['id'] : 0],
                    $id ? [':id' => $id] : [],
                    $search4Lang ? [':lang' => $lang] : [],
                    $hpid ? [':hpid' => $hpid] : [],
                    $search ? [':search' => $search] : []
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
            $ret[$c] = $this->getPost(
                $row,
                [
                    'project' => $project,
                    'truncate' => $truncate,
                ]
            );
            ++$c;
        }

        return $search ? $this->addMatchedComments($ret, $search) : $ret;
    }

    /**
     * addMatchedComments returns $posts (from getPost) where each post has in matchedcomments_a
     * its comments that match $search, oldest first, at most MAX_MATCHED_COMMENTS: the words
     * match or the comment contains $search (as search_matches does), or the comment has the
     * hashtag $search. The comments of the users in the blacklist are not read.
     * A comment has: hcid_n, uid_n (the id of the comment in its post), from_n, from4link_n,
     * fromid_n, avatar64_n, message_n, date_n, time_n, timestamp_n and link_n (the comment on
     * the page of the post).
     */
    public function addMatchedComments(array $posts, $search)
    {
        if (preg_match('/^#([\w]{1,44})$/iu', $search, $tag)) {
            // \w: letters, digits and _, nothing to escape in the regular expression
            $condition = 'c.message ~* :search';
            $search = '(^|[^[:alnum:]_])#'.$tag[1].'([^[:alnum:]_]|$)';
        } else {
            $condition = '(search_vector(c.lang, c.message) @@ search_query(:search) OR c.message ILIKE search_pattern(:search))';
        }

        foreach ([false, true] as $project) {
            $index = [];
            foreach ($posts as $i => $post) {
                $posts[$i]['matchedcomments_a'] ??= [];
                if (($post['type_n'] ?? '') === ($project ? 'project' : 'profile')) {
                    $index[(int) $post['hpid_n']] = $i;
                }
            }
            if (empty($index)) {
                continue;
            }

            if (!($stmt = Db::query(
                [
                    'SELECT c.hcid, c.hpid, c."from", c.message, EXTRACT(EPOCH FROM c."time") AS time
                    FROM "'.($project ? 'groups_' : '').'comments" c
                    WHERE c.hpid IN ('.implode(',', array_keys($index)).')
                        AND c."from" NOT IN (SELECT "to" FROM "blacklist" WHERE "from" = :me)
                        AND '.$condition.'
                    ORDER BY c.hcid',
                    [
                        ':me' => $this->user->isLogged() ? $_SESSION['id'] : 0,
                        ':search' => $search,
                    ],
                ],
                Db::FETCH_STMT
            ))) {
                continue;
            }

            while (($o = $stmt->fetch(PDO::FETCH_OBJ))) {
                $i = $index[(int) $o->hpid];
                if (count($posts[$i]['matchedcomments_a']) >= self::MAX_MATCHED_COMMENTS) {
                    continue;
                }
                $from = User::getUsername($o->from);
                $posts[$i]['matchedcomments_a'][] = [
                    'hcid_n' => $o->hcid,
                    'uid_n' => "c{$o->hcid}",
                    'fromid_n' => $o->from,
                    'from_n' => $from,
                    'from4link_n' => Utils::userLink($from),
                    'avatar64_n' => $this->user->getAvatar($o->from, 64),
                    'message_n' => $this->render($o->message, true, $project ? 'gc' : 'pc', 1, $o->hcid),
                    'date_n' => $this->user->getDate($o->time),
                    'time_n' => $this->user->getTime($o->time),
                    'timestamp_n' => $o->time,
                    'link_n' => '/'.$posts[$i]['to4link_n'].$posts[$i]['pid_n'].'#c'.$o->hcid,
                ];
            }
        }

        return $posts;
    }

    public function add($to, $message, $options = [])
    {
        extract($options);
        $news = !empty($news);
        $project = !empty($project);
        $language = !empty($language) ? $language : false;

        if ($language) {
            if (!in_array($language, System::getAvailableLanguages())) {
                return 'error: INVALID_LANGUAGE';
            }
        } else {
            $language = $this->user->getLanguage();
        }

        $table = ($project ? 'groups_' : '').'posts';

        $retStr = Db::query(
            [
                'INSERT INTO "'.$table.'" ("from","to","message","news","lang") VALUES (:id,:to,:message, :news, :language)',
                [
                    ':id' => $_SESSION['id'],
                    ':to' => $to,
                    ':message' => Comments::parseQuote($message),
                    ':news' => $news ? 'true' : 'false',
                    ':language' => $language,
                ],
            ],
            Db::FETCH_ERRSTR
        );

        if ($retStr != Db::NO_ERRSTR) {
            return $retStr;
        }

        return $retStr;
    }

    /** The form of a new issue on GitHub with the last post of the user in ISSUE_BOARD; null: none. */
    public function issueUrl(string $message): ?string
    {
        $post = Db::query(
            [
                'SELECT p."pid", g."name" FROM "groups_posts" p JOIN "groups" g ON g."counter" = p."to" WHERE p."to" = :to AND p."from" = :id ORDER BY p."hpid" DESC LIMIT 1',
                [
                    ':to' => Config\ISSUE_BOARD,
                    ':id' => $_SESSION['id'],
                ],
            ],
            Db::FETCH_OBJ
        );

        return $post
            ? Issue::url($message, System::getScheme().'://'.Config\SITE_HOST.'/'.Utils::projectLink($post->name).$post->pid)
            : null;
    }

    public function reOpen($hpid, $project = false)
    {
        $table = ($project ? 'groups_' : '').'posts';

        if (!($obj = Db::query(
            [
                'SELECT "from","to","pid" FROM "'.$table.'" WHERE "hpid" = :hpid',
                [
                    ':hpid' => $hpid,
                ],
            ],
            Db::FETCH_OBJ
        )) ||
            !$this->canClose(['from' => $obj->from, 'to' => $obj->to], $project)
        ) {
            return 'ERROR';
        }

        return Db::query(
            [
                'UPDATE "'.$table.'" SET closed = FALSE WHERE hpid = :hpid',
                [
                    ':hpid' => $hpid,
                ],
            ],
            Db::FETCH_ERRSTR
        );
    }

    public function close($hpid, $project = false)
    {
        $table = ($project ? 'groups_' : '').'posts';

        if (!($obj = Db::query(
            [
                'SELECT "from","to","pid" FROM "'.$table.'" WHERE "hpid" = :hpid',
                [
                    ':hpid' => $hpid,
                ],
            ],
            Db::FETCH_OBJ
        )) ||
            !$this->canClose(['from' => $obj->from, 'to' => $obj->to], $project)
        ) {
            return 'ERROR';
        }

        return Db::query(
            [
                'UPDATE "'.$table.'" SET closed = TRUE WHERE hpid = :hpid',
                [
                    ':hpid' => $hpid,
                ],
            ],
            Db::FETCH_ERRSTR
        );
    }

    public function delete($hpid, $project = true)
    {
        $table = ($project ? 'groups_' : '').'posts';

        if (!($obj = Db::query(
            [
                'SELECT "from","to" FROM "'.$table.'" WHERE "hpid" = :hpid',
                [
                    ':hpid' => $hpid,
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return false;
        }

        return $this->canRemove(['from' => $obj->from, 'to' => $obj->to], $project) &&
            Db::NO_ERRNO == Db::query(
                [
                    'DELETE FROM "'.$table.'" WHERE "hpid" = :hpid',
                    [
                        ':hpid' => $hpid,
                    ],
                ],
                Db::FETCH_ERRNO
            );
    }

    public function edit($hpid, $message, $project = false)
    {
        $message = Comments::parseQuote($message);
        $table = ($project ? 'groups_' : '').'posts';

        if (!($obj = Db::query(
            [
                'SELECT "from","to","pid" FROM "'.$table.'" WHERE "hpid" = :hpid',
                [
                    ':hpid' => $hpid,
                ],
            ],
            Db::FETCH_OBJ
        )) ||
            !$this->canEdit(['from' => $obj->from, 'to' => $obj->to], $project)
        ) {
            return 'ERROR';
        }

        return Db::query(
            [
                'UPDATE "'.$table.'" SET "message" = :message WHERE "hpid" = :hpid',
                [
                    ':message' => $message,
                    ':hpid' => $hpid,
                ],
            ],
            Db::FETCH_ERRSTR
        );
    }

    /**
     * Whether the user of this session (or the guest) can read post $hpid: the post of a
     * project as its page shows it (Project::canSee), the post of a profile if it is not a
     * private profile or the reader is logged. False when the post doesn't exist.
     */
    public function canSeePost($hpid, $project = false): bool
    {
        if (!is_numeric($hpid)) {
            return false;
        }

        if ($project) {
            $o = Db::query(
                ['SELECT "to" FROM "groups_posts" WHERE "hpid" = :hpid', [':hpid' => $hpid]],
                Db::FETCH_OBJ
            );

            return $o && $this->project->isVisibleToMe($o->to);
        }

        $o = Db::query(
            [
                'SELECT u."private" FROM "posts" p JOIN "users" u ON u.counter = p."to" WHERE p."hpid" = :hpid',
                [':hpid' => $hpid],
            ],
            Db::FETCH_OBJ
        );

        return $o && ($this->user->isLogged() || !$o->private);
    }

    /**
     * Whether the author of the post $id (or of the comment, with $comment) is in the blacklist of
     * the user of this session: the lists hide it, and who asks for it alone must not find it.
     */
    public function isFromBlacklisted($id, $project = false, $comment = false): bool
    {
        if (!is_numeric($id)) {
            return false;
        }

        $o = Db::query(
            [
                'SELECT "from" FROM "'.($project ? 'groups_' : '').($comment ? 'comments' : 'posts').'"
                WHERE "'.($comment ? 'hcid' : 'hpid').'" = :id',
                [':id' => $id],
            ],
            Db::FETCH_OBJ
        );

        return $o && $this->user->hasInBlacklist($o->from);
    }

    /** Whether the user of this session (or the guest) can read comment $hcid: if they can read its post. */
    public function canSeeComment($hcid, $project = false): bool
    {
        if (!is_numeric($hcid)) {
            return false;
        }

        $o = Db::query(
            ['SELECT "hpid" FROM "'.($project ? 'groups_' : '').'comments" WHERE "hcid" = :hcid', [':hcid' => $hcid]],
            Db::FETCH_OBJ
        );

        return $o && $this->canSeePost($o->hpid, $project);
    }

    public function canClose($post, $project = false)
    {
        return $this->canRemove($post, $project);
    }

    public function canEdit($post, $project = false)
    {
        return $this->user->isLogged() && (
            $project ?
            in_array($_SESSION['id'], array_merge((array) $this->project->getMembers($post['to']), (array) $this->project->getOwner($post['to']), (array) $post['from']))
            : $_SESSION['id'] == $post['from']
        );
    }

    public function canRemove($post, $project = false)
    {
        return $this->user->isLogged() && (
            $project
            ? in_array(
                $_SESSION['id'],
                array_merge(
                    (array) $this->project->getMembers($post['to']),
                    (array) $this->project->getOwner($post['to']),
                    (array) $post['from']
                )
            )
            : in_array($_SESSION['id'], [$post['to'], $post['from']])
        );
    }

    public function canShowLock($post, $project = false)
    {
        $table = ($project ? 'groups_' : '').'comments';

        return $this->user->isLogged() && (
            (
                $project
                ? $_SESSION['id'] == $post['from']
                : in_array($_SESSION['id'], [$post['from'], $post['to']])
            ) ||
            Db::query(
                [
                    'SELECT DISTINCT "from" FROM "'.$table.'" WHERE "hpid" = :hpid AND "from" = :id',
                    [
                        ':hpid' => $post['hpid'],
                        ':id' => $_SESSION['id'],
                    ],
                ],
                Db::ROW_COUNT
            ) > 0
        );
    }

    public static function stripTags($message)
    {
        $cache = "bbcodes".Config\SITE_HOST;

        if (!($bbcodes = Utils::apcu_get($cache))) {
            $bbcodes = Utils::apcu_set($cache, fn () => json_decode(file_get_contents($_SERVER['DOCUMENT_ROOT'].'/data/bbcode.json')), 3600);
        }
        // bbcodes dict["name"] = [array, of, open, close, tags]

        foreach ($bbcodes as $tags) {
            foreach ($tags as $tag) {
                if (!str_contains($tag, ']')) {

                    //$message = preg_replace('/' + preg_quote($tag, '/') + '[^\]]*]/i', '', $message);
                    $message = preg_replace('/'.preg_quote($tag, '/').'[^\]]+?]/i', '', $message);
                } else {
                    $message = str_ireplace($tag, '', $message);
                }
            }
        }
        return $message;
    }

    public function getThumbs($hpid, $project = false)
    {
        $table = ($project ? 'groups_' : '').'thumbs';

        $ret = Db::query(
            [
                'SELECT SUM("vote") AS "sum" FROM "'.$table.'" WHERE "hpid" = :hpid GROUP BY hpid',
                [
                    ':hpid' => $hpid,
                ],

            ],
            Db::FETCH_OBJ
        );

        return $ret->sum ?? 0;
    }

    public function getRevisionsNumber($hpid, $project = false)
    {
        $table = ($project ? 'groups_' : '').'posts_revisions';

        $ret = Db::query(
            [
                'SELECT COALESCE( MAX("rev_no"), 0 )  AS "rev_no" FROM "'.$table.'" WHERE "hpid" = :hpid',
                [
                    ':hpid' => $hpid,
                ],

            ],
            Db::FETCH_OBJ
        );

        return $ret->rev_no ?? 0;
    }

    public function getRevision($hpid, $number, $project = false)
    {
        $table = ($project ? 'groups_' : '').'posts_revisions';

        return Db::query(
            [
                'SELECT message, EXTRACT(EPOCH FROM "time") AS time FROM "'.$table.'" WHERE "hpid" = :hpid AND "rev_no" = :number',
                [

                    ':hpid' => $hpid,
                    ':number' => $number,
                ],

            ],
            Db::FETCH_OBJ
        );
    }

    public function getUserThumb($hpid, $project = false)
    {
        if (!$this->user->isLogged()) {
            return 0;
        }
        $table = $project ? 'groups_thumbs' : 'thumbs';

        $ret = Db::query(
            [
                'SELECT "vote" FROM "'.$table.'" WHERE "hpid" = :hpid AND "from" = :from',
                [
                    ':hpid' => $hpid,
                    ':from' => $_SESSION['id'],
                ],

            ],
            Db::FETCH_OBJ
        );

        return $ret->vote ?? 0;
    }

    public function setThumbs($hpid, $vote, $project = false)
    {
        if (!$this->user->isLogged()) {
            return Utils::$REGISTER_DB_MESSAGE;
        }

        if (!$this->canSeePost($hpid, $project)) {
            return 'ERROR';
        }

        $table = ($project ? 'groups_' : '').'thumbs';

        return Db::query(
            [
                'INSERT INTO '.$table.'(hpid, "from", vote) VALUES(:hpid, :from, :vote)',
                [
                    ':hpid' => (int) $hpid,
                    ':from' => (int) $_SESSION['id'],
                    ':vote' => (int) $vote,
                ],
            ],
            Db::FETCH_ERRSTR
        );
    }

    // phpcs:ignore Generic.Metrics.CyclomaticComplexity
    public function getPost($dbPost, $options = [])
    {
        extract($options);
        $project = !empty($project);
        $truncate = !empty($truncate);
        $inHome = !empty($inHome);

        if (is_object($dbPost)) {
            $dbPost = (array) $dbPost;
        } elseif (is_numeric($dbPost)) {
            //hpid

            if ($inHome) {
                $table = 'messages';
            } else {
                $table = ($project ? 'groups_' : '').'posts';
            }

            if (!($o = Db::query(
                [
                    'SELECT p.*, EXTRACT(EPOCH FROM p."time") AS time FROM "'.$table.'" p WHERE p."hpid" = :hpid'.($inHome ? ' AND p.type = '.($project ? '0' : '1') : ''),
                    [
                        ':hpid' => $dbPost,
                    ],
                ],
                Db::FETCH_OBJ
            ))
            ) {
                return new \stdClass();
            }
            $dbPost = (array) $o;
        }

        $logged = $this->user->isLogged();

        if (!($from = User::getUsername($dbPost['from']))) {
            $from = '';
        }

        $toFunc = $project
            ? [__NAMESPACE__.'\\Project', 'getName']
            : [__NAMESPACE__.'\\User', 'getUsername'];

        $toFuncLink = [__NAMESPACE__.'\\Utils', ($project ? 'project' : 'user').'Link'];

        if (!($to = $toFunc($dbPost['to']))) {
            $to = '';
        }

        $ret = [];
        $ret['thumbs_n'] = $this->getThumbs($dbPost['hpid'], $project);
        $ret['revisions_n'] = $this->getRevisionsNumber($dbPost['hpid'], $project);
        $ret['uthumb_n'] = $this->getUserThumb($dbPost['hpid'], $project);
        $ret['reactions_n'] = new Reactions($this->user)->bar((int) $dbPost['hpid'], Reactions::POST, $project);
        $ret['pid_n'] = $dbPost['pid'];
        $ret['news_b'] = $dbPost['news'];
        $ret['language_n'] = $dbPost['lang'];
        $ret['from4link_n'] = Utils::userLink($from);
        $ret['to4link_n'] = $toFuncLink($to);
        $ret['fromid_n'] = $dbPost['from'];
        $ret['toid_n'] = $dbPost['to'];
        $ret['fromavatar64_n'] = $this->user->getAvatar($dbPost['from'], 64);
        $ret['from_n'] = $from;
        $ret['to_n'] = $to;
        $ret['date_n'] = $this->user->getDate($dbPost['time']);
        $ret['time_n'] = $this->user->getTime($dbPost['time']);
        $ret['timestamp_n'] = $dbPost['time'];

        $ret['canclosepost_b'] = $this->canClose($dbPost, $project);
        $ret['closed_b'] = $dbPost['closed'];
        $ret['canremovepost_b'] = $this->canRemove($dbPost, $project);
        $ret['caneditpost_b'] = $this->canEdit($dbPost, $project);
        $ret['canshowlock_b'] = $this->canShowLock($dbPost, $project);
        $ret['lock_b'] = $this->user->hasLocked($dbPost, $project);

        $ret['canshowlurk_b'] = $logged ? !$ret['canshowlock_b'] : false;
        $ret['lurk_b'] = $this->user->hasLurked($dbPost, $project);

        $ret['canshowbookmark_b'] = $logged;
        $ret['bookmark_b'] = $this->user->hasBookmarked($dbPost, $project);

        $ret['message_n'] = $this->render($dbPost['message'], $truncate, $project ? 'g' : 'u', $ret['pid_n'], $ret['toid_n']);
        if (!$project && $dbPost['to'] == Config\USERS_NEWS) {
            $ret['message_n'] = $this->parseNews($ret['message_n']);
        }
        $ret['postcomments_n'] = $this->countComments($dbPost['hpid'], $project);
        $ret['hpid_n'] = $dbPost['hpid'];
        $ret['type_n'] = $inHome ? ($dbPost['type'] == '0' ? 'project' : 'profile') : ($project ? 'project' : 'profile');

        return $ret;
    }

    public function countComments($hpid, $project = false)
    {
        $table = ($project ? 'groups_' : '').'comments';
        if ($this->user->isLogged()) {
            if (!($o = Db::query(
                [
                    'SELECT COUNT("hcid") AS cc FROM "'.$table.'" WHERE "hpid" = :hpid AND "from" NOT IN (SELECT "to" FROM "blacklist" WHERE "from" = :id)'.
                    (
                        $project
                        ? ''
                        : ' AND "to" NOT IN (SELECT "to" FROM "blacklist" WHERE "from" = :id)'
                    ),
                    [
                        ':hpid' => $hpid,
                        ':id' => $_SESSION['id'],
                    ],
                ],
                Db::FETCH_OBJ
            ))
            ) {
                return 0;
            }
        } else {
            if (!($o = Db::query(
                [
                    'SELECT COUNT("hcid") AS cc FROM "'.$table.'" WHERE "hpid" = :hpid',
                    [
                        ':hpid' => $hpid,
                    ],
                ],
                Db::FETCH_OBJ
            ))
            ) {
                return 0;
            }
        }

        return $o->cc;
    }
}
