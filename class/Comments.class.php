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
use PDO;

class Comments extends Messages
{
    public function __construct()
    {
        parent::__construct();
    }

    public function canEdit($comment, $project = false)
    {
        return $comment['editable'] && $this->user->isLogged() && $comment['from'] == $_SESSION['id'];
    }

    public function canRemove($comment, $project = false)
    {
        if (!$this->user->isLogged()) {
            return false;
        }

        if ($project) {
            $canremoveusers = array_merge(
                $this->project->getMembersAndOwnerFromHpid($comment['hpid']),
                (array) $comment['from']
            );
        } else {
            if (!($owner = Db::query(
                [
                        'SELECT "to" FROM "posts" WHERE "hpid" = :hpid',
                        [
                            ':hpid' => $comment['hpid'],
                        ],
                    ],
                Db::FETCH_OBJ
            ))) {
                return false;
            }

            $canremoveusers = [$owner->to, $comment['from'], $comment['to']];
        }

        return in_array($_SESSION['id'], $canremoveusers);
    }

    public function edit($hcid, $message, $project = false)
    {
        $message = static::parseQuote($message);
        $table = ($project ? 'groups_' : '').'comments';

        if (!($obj = Db::query(
            [
                'SELECT "editable", "from", "hpid" FROM "'.$table.'" WHERE "hcid" = :hcid',
                [
                    ':hcid' => $hcid,
                ],
            ],
            Db::FETCH_OBJ
        )) ||
            !$this->canEdit((array) $obj, $project)
        ) {
            return 'ERROR';
        }

        return Db::query(
            [
                'UPDATE "'.$table.'" SET "message" = :message WHERE "hcid" = :hcid',
                [
                    ':message' => $message,
                    ':hcid' => $hcid,
                ],
            ],
            Db::FETCH_ERRSTR
        );
    }

    private function getArray($res, $hpid, $luck, $project, $blist, $users, $cg, $times, $lkd)
    {
        $i = 0;
        $ret = [];
        $reactions = new Reactions($this->user);

        while (($o = $res->fetch(PDO::FETCH_OBJ))) {
            if (in_array($o->from, $blist)) {
                continue;
            }

            $ret[$i]['fromid_n'] = $o->from;
            $ret[$i]['avatar64_n'] = $this->user->getAvatar($o->from, 64);
            $ret[$i]['toid_n'] = $o->to;
            $ret[$i]['from_n'] = $users[$o->from];
            $ret[$i]['uid_n'] = "c{$o->hcid}";
            $ret[$i]['from4link_n'] = Utils::userLink($users[$o->from]);
            $ret[$i]['message_n'] = parent::render($o->message, true, $cg, 1, $o->hcid);
            $ret[$i]['date_n'] = $this->user->getDate($o->time);
            $ret[$i]['time_n'] = $this->user->getTime($o->time);
            $ret[$i]['timestamp_n'] = $o->time;
            $ret[$i]['hcid_n'] = $o->hcid;
            $ret[$i]['hpid_n'] = $hpid;
            $ret[$i]['thumbs_n'] = $this->getThumbs($o->hcid, $project);
            $ret[$i]['uthumb_n'] = $this->getUserThumb($o->hcid, $project);
            $ret[$i]['reactions_n'] = $reactions->bar((int) $o->hcid, Reactions::COMMENT, (bool) $project);
            $ret[$i]['revisions_n'] = $this->getRevisionsNumber($o->hcid, $project);
            $ret[$i]['caneditcomment_b'] = $this->canEdit((array) $o);

            if ($luck) {
                $ret[$i]['canshowlock_b'] = false;
                if (isset($lkd[$o->from]) && !in_array($o->from, $times) && ($_SESSION['id'] != $o->from)) {
                    $ret[$i]['lock_b'] = true;
                    $times[] = $o->from;
                    $ret[$i]['canshowlock_b'] = true;
                } elseif (!in_array($o->from, $times) && ($_SESSION['id'] != $o->from)) {
                    $ret[$i]['lock_b'] = false;
                    $times[] = $o->from;
                    $ret[$i]['canshowlock_b'] = true;
                }
            } else {
                $ret[$i]['canshowlock_b'] = $ret[$i]['lock_b'] = false;
            }

            $ret[$i]['canremove_b'] = $this->canRemove((array) $o, $project);

            ++$i;
        }

        return $ret;
    }

    // phpcs:ignore Generic.Metrics.CyclomaticComplexity
    private function showControl($from, $to, $hpid, $pid, $project = null, $olderThanMe = null, $maxNum = null, $startFrom = 0, $singleComment = false)
    {
        if (!$project && in_array($to, $this->user->getBlacklist())) { // $to is in my blacklist -> don't show comments
            return [];
        }

        $glue = $project ? 'groups_' : '';
        $useLimitedQuery = is_numeric($maxNum) && is_numeric($startFrom);

        $queryArr = $olderThanMe
            ? [
                'SELECT "from","to",EXTRACT(EPOCH FROM "time") AS time,"message","hcid", "editable", "hpid"
                FROM "'.$glue.'comments"
                WHERE "hpid" = :hpid AND "hcid" > :hcid
                      AND "from" NOT IN (SELECT "to" FROM "blacklist" WHERE "from" = :id)
                ORDER BY "hcid"',
                    [
                        ':hpid' => $hpid,
                        ':hcid' => $olderThanMe,
                        ':id' => $_SESSION['id'],
                    ],
                ]
                : (
                    $useLimitedQuery // sort by hcid, descending, then reverse the order (ascending)
                    ? [
                        'SELECT q.from, q.to, EXTRACT(EPOCH FROM q.time) AS time, q.message, q.hcid, q.editable, q.hpid FROM (
                            SELECT "from", "to", "time", "message", "hcid", "editable", "hpid"
                            FROM "'.$glue.'comments"
                            WHERE "hpid" = :hpid '.($singleComment ? 'AND "hcid" = :hcid' : '').'
                                AND "from" NOT IN (SELECT "to" FROM "blacklist" WHERE "from" = :id)
                            ORDER BY "hcid" DESC LIMIT :limit OFFSET :offset
                        ) AS q ORDER BY q.hcid ASC',
                        array_merge(
                            [
                                ':hpid' => $hpid,
                                ':id' => $_SESSION['id'],
                                ':limit' => $maxNum,
                                ':offset' => $startFrom,
                            ],
                            $singleComment ? [':hcid' => $singleComment] : []
                        ),
                    ]
                    : [
                        'SELECT "from","to",EXTRACT(EPOCH FROM "time") AS time,"message","hcid", "editable", "hpid"
                        FROM "'.$glue.'comments"
                        WHERE "hpid" = :hpid
                            AND "from" NOT IN (SELECT "to" FROM "blacklist" WHERE "from" = :id)
                         ORDER BY "hcid"',
                            [
                                ':hpid' => $hpid,
                                ':id' => $_SESSION['id'],
                            ],
                        ]
                );

        if (!($res = Db::query($queryArr, Db::FETCH_STMT))) {
            return false;
        }

        if (
            !($f = Db::query(['SELECT DISTINCT "from" FROM "'.$glue.'comments" WHERE "hpid" = :hpid', [':hpid' => $hpid]], Db::FETCH_STMT)) ||
            !($ll = Db::query(['SELECT "from" FROM "'.$glue.'comments_no_notify" WHERE "hpid" = :hpid AND "to" = :id', [':hpid' => $hpid, ':id' => $_SESSION['id']]], Db::FETCH_STMT)) || //quelli da non notificare
            !($r = ($useLimitedQuery ? true : Db::query(['SELECT "to" AS a FROM "blacklist" WHERE "from" = ?', [$_SESSION['id']]], Db::FETCH_STMT)))
        ) {
            return false;
        }

        $times = $users = $nonot = $lkd = $blist = $ret = [];

        if (!$useLimitedQuery) {
            $blist = $r->fetchAll(PDO::FETCH_COLUMN);
        }

        while (($o = $f->fetch(PDO::FETCH_OBJ))) {
            $users[$o->from] = User::getUsername($o->from);
            $nonot[] = $o->from;
        }

        $nonot[] = $from;
        $nonot[] = $to;

        $luck = in_array($_SESSION['id'], $nonot);

        while (($o = $ll->fetch(PDO::FETCH_OBJ))) {
            $lkd[$o->from] = User::getUsername($o->from);
        }

        $cg = $project ? 'gc' : 'pc'; //per txt version code in commenti

        $ret = $this->getArray($res, $hpid, $luck, $project, $blist, $users, $cg, $times, $lkd);

        /* Per il beforeHcid, nel caso in cui nella fase di posting si siano uniti gli ultimi messaggi
        allora l'hpid passato dev'essere quello dell'ultimo messaggio e glielo fetcho. Se non lo è ritorna empty */
        if ($olderThanMe && empty($ret)) {
            if (!($res = Db::query(['SELECT "from","to",EXTRACT(EPOCH FROM "time") AS time,"message","hcid", "editable", "hpid" FROM "'.$glue.'comments" WHERE "hpid" = :hpid AND "hcid" = :hcid ORDER BY "hcid"', [':hpid' => $hpid, ':hcid' => $olderThanMe]], Db::FETCH_STMT))) {
                return false;
            }
            $ret = $this->getArray($res, $hpid, $luck, $project, $blist, $users, $cg, $times, $lkd);
        }

        // read: into the history, like the notifications read from the list. A comment alone is the
        // whole thread when the post was opened, not when it was asked for by its hcid
        if ($this->user->isLogged() && count($ret) > ($olderThanMe || $singleComment ? 1 : 0)) {
            Notification::markCommentsRead($hpid, $project);
        }

        return $ret;
    }

    public function add($hpid, $message, $project = false)
    {
        $posts = ($project ? 'groups_' : '').'posts';
        $comments = ($project ? 'groups_' : '').'comments';

        if (!$this->canSeePost($hpid, $project)) {
            return 'ERROR';
        }

        if (!($stmt = Db::query(
            [
                'SELECT "hpid","from","hcid","message", "editable", (SELECT "closed" FROM "'.$posts.'" WHERE "hpid" = :hpid) AS "closed" FROM "'.$comments.'" WHERE "hpid" = :hpid AND "hcid" = (SELECT MAX("hcid") FROM "'.$comments.'" WHERE "hpid" = :hpid)',
                    [
                        ':hpid' => $hpid,
                    ],
            ],
            Db::FETCH_STMT
        ))) {
            return 'ERROR';
        }

        $message = static::parseQuote($message);

        if (($user = $stmt->fetch(PDO::FETCH_OBJ))) {
            $expl = explode("\n\n", $user->message);
            $lastAppendedMessage = $expl[count($expl) - 1];

            if (trim($lastAppendedMessage) === $message) { // ===: "1" == "+1", they are numbers
                return 'error: FLOOD';
            } //simulate Db response

            // on a closed post it is a new comment, that the database refuses
            if ($user->from == $_SESSION['id'] && $user->editable && !$user->closed) {
                return $this->append($user, $message, $project);
            }
        }

        return Db::query(
            [
                'INSERT INTO "'.$comments.'" ("from","hpid","message") VALUES (:from,:hpid,:message)',
                    [
                        ':from' => $_SESSION['id'],
                        ':hpid' => $hpid,
                        ':message' => $message,
                    ],
                ],
            Db::FETCH_ERRSTR
        );
    }

    public static function getMessage($hcid, $project = false)
    {
        $table = ($project ? 'groups_' : '').'comments';

        if (!is_numeric($hcid) || !($o = Db::query(
            [
                'SELECT "message" FROM "'.$table.'" WHERE "hcid" = :hcid',
                [
                    ':hcid' => $hcid,
                ],
            ],
            Db::FETCH_OBJ
        ))
        ) {
            return '';
        }

        return $o->message;
    }

    private static function getUsernameFromCid($hcid, $project = false)
    {
        $table = ($project ? 'groups_' : '').'comments';
        if (!($o = Db::query(['SELECT "from" FROM "'.$table.'" WHERE "hcid" = :hcid', [':hcid' => $hcid]], Db::FETCH_OBJ))) {
            return '';
        }

        return User::getUsername($o->from);
    }

    private static function getURLFromCid($hcid, $project = false)
    {
        $prefix = $project ? 'groups_' : '';

        if (!($o = Db::query([
            'SELECT p.to, p.pid FROM "'.$prefix.'posts" p INNER JOIN "'.$prefix.'comments" c ON c."hcid" = :hcid AND c.hpid = p.hpid',
            [
                ':hcid' => $hcid,
            ],
        ], Db::FETCH_OBJ))) {
            return System::getCurrentHostAddress();
        }

        return System::getCurrentHostAddress().($project ? Utils::projectLink(Project::getName($o->to)) : Utils::userLink(User::getUsername($o->to))).$o->pid.'#c'.$hcid;
    }

    public function getCommentsAfterHcid($hpid, $hcid, $project = false)
    {
        $table = ($project ? 'groups_' : '').'posts';
        if (!($o = Db::query(
            [
                'SELECT "to","pid","from" FROM "'.$table.'" WHERE "hpid" = :hpid',
                [
                    ':hpid' => $hpid,
                ],
            ],
            Db::FETCH_OBJ
        ))
        ) {
            return false;
        }

        return $this->showControl($o->from, $o->to, $hpid, $o->pid, $project, $hcid);
    }

    public function getLastComments($hpid, $num, $cycle = 0, $project = false)
    {
        $table = ($project ? 'groups_' : '').'posts';
        if ($num > 10 || $cycle > 200 || $num <= 0 || $cycle < 0 ||
            !(
                $o = Db::query(
                    [
                    'SELECT "to","pid","from" FROM "'.$table.'" WHERE "hpid" = :hpid',
                    [
                        ':hpid' => $hpid,
                    ],
                ],
                    Db::FETCH_OBJ
                )
            )
        ) {
            return false;
        }

        return $this->showControl($o->from, $o->to, $hpid, $o->pid, $project, false, $num, $cycle * $num);
    }

    public function getAll($hpid, $project = false)
    {
        $table = ($project ? 'groups_' : '').'posts';

        if (!($o = Db::query(
            [
                    'SELECT "to","pid","from" FROM "'.$table.'" WHERE "hpid" = :hpid',
                    [
                        ':hpid' => $hpid,
                    ],
                ],
            Db::FETCH_OBJ
        ))) {
            return false;
        }

        return $this->showControl($o->from, $o->to, $hpid, $o->pid, $project);
    }

    public function get($hcid, $project = false)
    {
        $commentTable = ($project ? 'groups_' : '').'comments';
        $postTable = ($project ? 'groups_' : '').'posts';

        if (!($o = Db::query(
            [
                'SELECT "hpid" FROM "'.$commentTable.'" WHERE "hcid" = :hcid',
                [
                    ':hcid' => $hcid,
                ],
            ],
            Db::FETCH_OBJ
        ))
        ) {
            return 'ERROR';
        }

        $hpid = $o->hpid;

        if (!($o = Db::query(
            [
                'SELECT "to","pid","from" FROM "'.$postTable.'" WHERE "hpid" = :hpid',
                [
                    ':hpid' => $hpid,
                ],
            ],
            Db::FETCH_OBJ
        ))) {
            return 'ERROR';
        }

        return $this->showControl($o->from, $o->to, $hpid, $o->pid, $project, false, 1, 0, $hcid);
    }

    public function delete($hcid, $project = false)
    {
        if ($project) {
            if (!($o = Db::query(['SELECT "hpid","from","to",EXTRACT(EPOCH FROM "time") AS time FROM "groups_comments" WHERE "hcid" = :hcid', [':hcid' => $hcid]], Db::FETCH_OBJ))) {
                return false;
            }

            if ($this->canRemove((array) $o, $project)) {
                if (
                    // this comment: by "from", "to" and "time" it was any of the author's in the project at that time
                    Db::NO_ERRNO != Db::query(['DELETE FROM "groups_comments" WHERE "hcid" = :hcid', [':hcid' => $hcid]], Db::FETCH_ERRNO) ||
                    Db::NO_ERRNO != Db::query(['DELETE FROM "groups_comments_notify" WHERE "from" = :from AND "hpid" = :hpid AND "time" = TO_TIMESTAMP(:time)', [':from' => $o->from, ':hpid' => $o->hpid, ':time' => $o->time]], Db::FETCH_ERRNO)
                ) {
                    return false;
                }
            } else {
                return false;
            }

            if (!($c = Db::query(['SELECT COUNT("hcid") AS cc FROM "groups_comments" WHERE "hpid" = :hpid AND "from" = :id', [':hpid' => $o->hpid, ':id' => $o->from]], Db::FETCH_OBJ))) {
                return false;
            }

            if ($c->cc == 0) {
                if (Db::NO_ERRNO != Db::query(['DELETE FROM "groups_comments_no_notify" WHERE "to" = :id AND "hpid" = :hpid', [':id' => $o->from, ':hpid' => $o->hpid]], Db::FETCH_ERRNO)) {
                    return false;
                }
            }

            return true;
        }

        //profile
        if (!($o = Db::query(['SELECT "hpid","from","to",EXTRACT(EPOCH FROM "time") AS time FROM "comments" WHERE "hcid" = :hcid', [':hcid' => $hcid]], Db::FETCH_OBJ))) {
            return false;
        }

        if ($this->canRemove((array) $o, $project)) {
            $ok = (
                Db::query(['DELETE FROM "comments" WHERE "hcid" = :hcid', [':hcid' => $hcid]], Db::FETCH_ERRNO) == Db::NO_ERRNO
            &&
            Db::query(['DELETE FROM "comments_notify" WHERE "from" = :from AND "hpid" = :hpid AND "time" = TO_TIMESTAMP(:time)', [':from' => $o->from, ':hpid' => $o->hpid, ':time' => $o->time]], Db::FETCH_ERRNO)  == Db::NO_ERRNO
            );

            if ($ok) {
                if (!($c = Db::query(['SELECT COUNT("hcid") AS cc FROM "comments" WHERE "hpid" = :hpid AND "from" = :id', [':hpid' => $o->hpid, ':id' => $o->from]], Db::FETCH_OBJ))) {
                    return false;
                }

                if ($c->cc == 0) {
                    if (Db::NO_ERRNO != Db::query(['DELETE FROM "comments_no_notify" WHERE "to" = :id AND "hpid" = :hpid', [':id' => $o->from, ':hpid' => $o->hpid]], Db::FETCH_ERRNO)) {
                        return false;
                    }
                }

                return true;
            }
        }

        return false;
    }

    private function append($oldMsgObj, $parsedMessage, $project = false)
    {
        if (empty($parsedMessage)) {
            return 'error: NO_EMPTY_MESSAGE';
        }

        return Db::query(
            [
                'UPDATE "'.($project ? 'groups_' : '').'comments" SET message = message || :message WHERE "hcid" = :hcid',
                [
                    ':message' => "\n\n".$parsedMessage,
                    ':hcid' => $oldMsgObj->hcid,
                ],
            ],
            Db::FETCH_ERRSTR
        );
    }

    public function getRevisionsNumber($hcid, $project = false)
    {
        $table = ($project ? 'groups_' : '').'comments_revisions';

        $ret = Db::query(
            [
                'SELECT COALESCE( MAX("rev_no"), 0 )  AS "rev_no" FROM "'.$table.'" WHERE "hcid" = :hcid',
                    [
                        ':hcid' => $hcid,
                    ],
                ],
            Db::FETCH_OBJ
        );

        return $ret->rev_no ?? 0;
    }

    public function getRevision($hcid, $number, $project = false)
    {
        $table = ($project ? 'groups_' : '').'comments_revisions';

        return Db::query(
            [
                'SELECT message, EXTRACT(EPOCH FROM "time") AS time FROM "'.$table.'" WHERE "hcid" = :hcid AND "rev_no" = :number',
                    [

                        ':hcid' => $hcid,
                        ':number' => $number,
                    ],
                ],
            Db::FETCH_OBJ
        );
    }

    public function getThumbs($hcid, $project = false)
    {
        $table = ($project ? 'groups_' : '').'comment_thumbs';

        $ret = Db::query(
            [
                'SELECT SUM("vote") AS "sum" FROM "'.$table.'" WHERE "hcid" = :hcid GROUP BY hcid',
                    [
                        ':hcid' => $hcid,
                    ],

                ],
            Db::FETCH_OBJ
        );

        return $ret->sum ?? 0;
    }

    public function getUserThumb($hcid, $project = false)
    {
        if (!$this->user->isLogged()) {
            return 0;
        }

        $table = ($project ? 'groups_' : '').'comment_thumbs';

        $ret = Db::query(
            [
                'SELECT "vote" FROM "'.$table.'" WHERE "hcid" = :hcid AND "from" = :from',
                [
                    ':hcid' => $hcid,
                    ':from' => $_SESSION['id'],
                ],

            ],
            Db::FETCH_OBJ
        );

        return $ret->vote ?? 0;
    }

    public function setThumbs($hcid, $vote, $project = false)
    {
        if (!$this->user->isLogged()) {
            return Utils::$REGISTER_DB_MESSAGE;
        }

        if (!$this->canSeeComment($hcid, $project)) {
            return 'ERROR';
        }

        $table = ($project ? 'groups_' : '').'comment_thumbs';

        return Db::query(
            [
                'INSERT INTO '.$table.' (hcid, "from", vote) VALUES(:hcid, :from, :vote)',
                    [
                        ':hcid' => (int) $hcid,
                        ':from' => (int) $_SESSION['id'],
                        ':vote' => (int) $vote,
                    ],
                ],
            Db::FETCH_ERRSTR
        );
    }

    /**
     * The message with its tags [quote=<hcid>|u] and [quote=<hcid>|p] (a project's) replaced by
     * the comments they quote. nerdz-api does the same (nerdz/quotes.go).
     */
    public static function parseQuote($message)
    {
        // a quote copies the comment into the message, for everyone who reads it: only the
        // comments the writer can read themselves (Messages::canSeeComment) are quoted
        $reader = null;
        $message = self::replaceQuotes((string) $message, function (string $hcid, bool $project) use (&$reader): string {
            $reader ??= new Messages();
            if (!$reader->canSeeComment($hcid, $project)) {
                return '';
            }
            $username = Comments::getUsernameFromCid($hcid, $project);

            // the tags of the quote on lines of their own (Markdown\Blocks): the
            // quoted comment is a block of the message
            return $username
                ? "\n[commentquote=[user]".html_entity_decode($username, ENT_QUOTES, 'UTF-8').'[/user] <small>[→ c'.$hcid.']('.preg_replace('#^https?://[^/]+#i', '', Comments::getURLFromCid($hcid, $project)).")</small>]\n".
                    trim((string) Comments::getMessage($hcid, $project))."\n[/commentquote]\n"
                : '';
        });

        // a quote alone in the comment leaves the blank lines of its tags around it
        return trim((string) preg_replace("#\n{3,}#", "\n\n", $message));
    }

    /**
     * Replaces the tags of a message with what $quote returns, ten of each kind at most (the
     * others are removed). A tag in code, `inline` or in a block, is text.
     *
     * @param callable(string, bool): string $quote the comment's hcid, and whether it is of a project
     */
    public static function replaceQuotes(string $message, callable $quote): string
    {
        $pattern = '#\[quote=([0-9]+)\|([up])\]#i';
        if (!preg_match($pattern, $message)) {
            return $message;
        }

        // a mark in the place of each tag: the Markdown parser tells which ones are in code
        $n = 0;
        $code = Markdown::codeText((string) preg_replace_callback($pattern, function () use (&$n): string {
            return "\u{E000}".$n++."\u{E001}";
        }, $message));

        $i = 0;
        $quoted = ['u' => 0, 'p' => 0];

        return (string) preg_replace_callback($pattern, function (array $m) use (&$i, &$quoted, $code, $quote): string {
            if (str_contains($code, "\u{E000}".$i++."\u{E001}")) {
                return $m[0];
            }
            $type = strtolower($m[2]);

            return ++$quoted[$type] > 10 ? '' : $quote($m[1], $type === 'p');
        }, $message);
    }
}
