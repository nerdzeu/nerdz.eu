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

class Trend
{
    private $user;

    public function __construct(private $tag = null)
    {
        $this->user = new User();
    }

    public function getNewest()
    {
        $ret = [];
        if (!($trends = Db::query(
            'select distinct t.tag, extract(epoch from t.time) as time
            from posts_classification t inner join (
                select lower(tag) as tag, max(time) as maxtime
                from posts_classification group by lower(tag)
            ) as tbl
            on lower(tbl.tag) = lower(t.tag) and tbl.maxtime = t.time
            order by time desc limit 10',
            Db::FETCH_OBJ,
            true
        ))) {
            return $ret;
        }

        $c = 0;
        foreach ($trends as $t) {
            $ret[$c]['trend_n'] = $t->tag;
            $ret[$c]['trend4link_n'] = urlencode($t->tag);
            $ret[$c]['lastat_n'] = $this->user->getDate($t->time);
            ++$c;
        }

        return $ret;
    }

    /**
     * The hashtags people talk about now, the best first: there can be none.
     * The formula is in the function trends of the database (nerdz-api, 028_trends.sql).
     *
     * @return list<array{trend_n: string, trend4link_n: string}>
     */
    public function getTrending(): array
    {
        return self::hashtags('SELECT tag FROM trends(10)');
    }

    /**
     * The hashtags the user $id uses the most, in the posts and in the comments.
     *
     * @param bool $guest who looks at them is not logged in: without the ones of the private boards and projects
     *
     * @return list<array{trend_n: string, trend4link_n: string}>
     */
    public static function ofUser(int $id, bool $guest): array
    {
        return self::hashtags(
            'SELECT tag FROM user_hashtags(:id, '.($guest ? 'true' : 'false').', 10)',
            [':id' => $id]
        );
    }

    /**
     * @param array<string, int> $params
     *
     * @return list<array{trend_n: string, trend4link_n: string}>
     */
    private static function hashtags(string $query, array $params = []): array
    {
        $result = Db::query([$query, $params], Db::FETCH_STMT);
        if (!$result) {
            return [];
        }

        /** @var list<string> $tags */
        $tags = $result->fetchAll(\PDO::FETCH_COLUMN);

        return array_map(
            static fn (string $tag): array => ['trend_n' => $tag, 'trend4link_n' => urlencode($tag)],
            $tags
        );
    }
}
