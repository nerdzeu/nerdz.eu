<?php

/*
Copyright (C) 2010-2026 Paolo Galeone <nessuno@nerdz.eu>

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

/** Who voted a post or a comment: what N.votes (static/js/jclass.js) shows. */
final class Votes
{
    /** How many voters come at once. */
    public const int PAGE = 50;

    private static function table(bool $comment, bool $project): string
    {
        return ($project ? 'groups_' : '').($comment ? 'comment_thumbs' : 'thumbs');
    }

    /** How many voted the message $id, up or down. */
    public static function count(int $id, bool $comment, bool $project): int
    {
        $o = Db::query(
            ['SELECT COUNT(*) AS cc FROM "'.self::table($comment, $project).'" WHERE "'.($comment ? 'hcid' : 'hpid').'" = :id AND vote <> 0', [':id' => $id]],
            Db::FETCH_OBJ
        );

        return $o ? (int) $o->cc : 0;
    }

    /**
     * A page of the voters of the message $id, the upvotes first, then the first to vote: the ones
     * after $after, the next of the page before. next is null in the last page.
     *
     * @return array{list: list<array{username: string, link: string, avatar: string, vote: int}>, next: ?string}
     */
    public static function page(int $id, bool $comment, bool $project, string $after = ''): array
    {
        $where = '';
        $values = [':id' => $id, ':n' => self::PAGE + 1];
        if (preg_match('#^(-?1)_([0-9]{1,18})$#D', $after, $m)) {
            $where = ' AND (t.vote < :vote OR (t.vote = :same AND t.counter > :counter))';
            $values += [':vote' => $m[1], ':same' => $m[1], ':counter' => $m[2]];
        }
        $rows = Db::query(
            [
                'SELECT t.counter, t.vote, u.username, u.email, u.avatar
                FROM "'.self::table($comment, $project).'" t JOIN users u ON u.counter = t."from"
                WHERE t."'.($comment ? 'hcid' : 'hpid').'" = :id AND t.vote <> 0'.$where.' ORDER BY t.vote DESC, t.counter LIMIT :n',
                $values,
            ],
            Db::FETCH_OBJ,
            true
        ) ?: [];
        $more = count($rows) > self::PAGE;
        $rows = array_slice($rows, 0, self::PAGE);
        $list = [];
        foreach ($rows as $row) {
            $list[] = [
                'username' => html_entity_decode((string) $row->username, ENT_QUOTES, 'UTF-8'),
                'link' => '/'.html_entity_decode(Utils::userLink((string) $row->username), ENT_QUOTES, 'UTF-8'),
                'avatar' => html_entity_decode(User::avatarUrl((string) $row->email, (string) $row->avatar, 64), ENT_QUOTES, 'UTF-8'),
                'vote' => (int) $row->vote,
            ];
        }
        $last = end($rows);

        return ['list' => $list, 'next' => $more && $last ? $last->vote.'_'.$last->counter : null];
    }
}
