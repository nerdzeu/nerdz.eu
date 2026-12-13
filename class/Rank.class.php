<?php

/*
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

/*
 * A user's rank, from the number of comments they wrote (profiles and projects).
 * Level names are the RANK_LEVEL_<n> strings of data/langs/<lang>/default.json.
 */
final class Rank
{
    // comments needed for each level
    public const array THRESHOLDS = [0, 1000, 3000, 5000, 7000, 10000, 15000, 20000, 30000, 50000, 100000, 200000, 300000, 424242];

    public static function level($comments)
    {
        $level = 0;
        foreach (static::THRESHOLDS as $i => $min) {
            if ($comments >= $min) {
                $level = $i;
            }
        }

        return $level;
    }

    public static function name($user, $level)
    {
        return $user->lang('RANK_LEVEL_'.$level);
    }

    /**
     * "<n> comments to <next level>", or '' at the top level.
     */
    public static function progress($user, $comments)
    {
        $next = static::level($comments) + 1;
        if (!isset(static::THRESHOLDS[$next])) {
            return '';
        }

        return sprintf($user->lang('RANK_NEXT'), static::THRESHOLDS[$next] - $comments, static::name($user, $next));
    }
}
