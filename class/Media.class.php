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

/**
 * The media host, nerdzeu/nerdz-media: the users upload their images and videos to its API
 * (api.nerdz.eu/v1/media, with the token of OAuth2::mediaToken), and it serves them from
 * Config\MEDIA_URL. An image is <id>.webp, a video <id>.webm with <id>.poster.webp, and every
 * file has <id>.thumb.webp; an id is 7 letters and digits. A profile picture is
 * <id>.<side>.webp, a square of each of AVATAR_SIDES (avatarUrl).
 */
final class Media
{
    // the limits of the media host (its configuration): what the pages tell the users
    public const int MAX_IMAGE_MB = 20;
    public const int MAX_VIDEO_MB = 100;
    public const int MAX_VIDEO_SECONDS = 60;

    /** Where the files are served, without the final slash: '' when not configured. */
    public static function url(): string
    {
        return rtrim((string) Config\MEDIA_URL, '/');
    }

    /** The host of url(), lowercase: '' when not configured. */
    public static function host(): string
    {
        return strtolower((string) parse_url(self::url(), PHP_URL_HOST));
    }

    /** Whether the users can upload: the files are served, and the website can issue the token. */
    public static function enabled(): bool
    {
        return self::host() !== '' && Config\API_URL !== '' && intval(Config\STREAM_CLIENT_ID) > 0;
    }

    // the sizes of a profile picture, the sides of its square in pixels: for a post or a comment,
    // for a list of users, for a profile (each is enough for the screens with two pixels a point)
    public const array AVATAR_SIDES = [64, 128, 256];

    /**
     * The profile picture $avatar (users.avatar) at one of AVATAR_SIDES: a file of the media host,
     * or 'avatar', its default picture, for who removed theirs. Null when the user never set one
     * there (''), or without the media host: it is the one of Gravatar (User::getAvatar).
     */
    public static function avatarUrl(string $avatar, int $side): ?string
    {
        if (self::url() === '' || !preg_match('#^([0-9A-Za-z]{7}|avatar)$#D', $avatar)) {
            return null;
        }

        return self::url()."/{$avatar}.{$side}.webp";
    }

    /** The id of the video at $url, a file of the media host (<id>.webm), or null. */
    public static function videoId(string $url): ?string
    {
        $base = self::url();
        if ($base === '' || !preg_match('#^'.preg_quote($base, '#').'/([0-9A-Za-z]{7})\.webm$#i', trim($url), $m)) {
            return null;
        }

        return $m[1];
    }
    /**
     * The media of $owner that anyone who can read them has seen: the files of the media host
     * (ready, still there) that appear in the posts and comments $owner wrote, among those the
     * reader can read: the rules of the rest of the site (Search::topic, Messages::canSeePost,
     * Project::isVisibleToMe), so what was only sent in a private message, or never used, is
     * never shown. Newest first, $limit of them after the file $older (an id), and whether there
     * are more. Each file has the post it was last used in.
     *
     * @param int   $viewer    the reader, 0 the guest
     * @param int[] $blacklist the users the reader blacklisted: their boards are not shown
     *
     * @return array{0: list<object>, 1: bool}
     */
    public static function publicList(int $owner, int $viewer, array $blacklist, string $older = '', int $limit = 24): array
    {
        if (self::url() === '' || ($older !== '' && !preg_match('#^[0-9A-Za-z]{7}$#', $older))) {
            return [[], false];
        }
        if (!self::hasTable()) {
            return [[], false];
        }

        [$uses, $params] = self::uses($owner, $viewer, $blacklist);

        $query = 'SELECT m.id, m.kind, m.width, m.height, m.duration, EXTRACT(EPOCH FROM m.created_at) AS created,
                u.pid, u.grp, COALESCE(uu.username, gg.name) AS dest
            FROM media m
            CROSS JOIN LATERAL (SELECT * FROM ('.$uses.') x ORDER BY t DESC LIMIT 1) u
            LEFT JOIN users uu ON NOT u.grp AND uu.counter = u."to"
            LEFT JOIN groups gg ON u.grp AND gg.counter = u."to"
            WHERE m.owner = :owner AND m.status = \'ready\' AND m.kind NOT IN (\'avatar\', \'reaction\')'.
            ($older !== '' ? ' AND (m.created_at, m.id) < (SELECT created_at, id FROM media WHERE id = :older)' : '').
            ' ORDER BY m.created_at DESC, m.id DESC LIMIT '.($limit + 1);

        if ($older !== '') {
            $params[':older'] = $older;
        }
        if (!($r = Db::query([$query, $params], Db::FETCH_STMT))) {
            return [[], false];
        }
        $rows = $r->fetchAll(\PDO::FETCH_OBJ);
        $more = count($rows) > $limit;

        return [array_slice($rows, 0, $limit), $more];
    }

    /**
     * How many files publicList() shows $viewer of $owner's ($owner themselves: all their
     * ready files, the ones their own tab manages). Kept 5 minutes: it is on every profile.
     *
     * @param int[] $blacklist
     */
    public static function publicCount(int $owner, int $viewer, array $blacklist): int
    {
        if (self::url() === '') {
            return 0;
        }
        $key = 'mediacount'.$owner.'-'.$viewer.Config\SITE_HOST;
        if (($n = Utils::apcu_get($key)) !== false && $n !== null) {
            return (int) $n;
        }

        return (int) Utils::apcu_set($key, function () use ($owner, $viewer, $blacklist): int {
            if (!self::hasTable()) {
                return 0;
            }
            if ($owner === $viewer) {
                $q = ['SELECT COUNT(*) AS n FROM media WHERE owner = :owner AND status = \'ready\' AND kind NOT IN (\'avatar\', \'reaction\')', [':owner' => $owner]];
            } else {
                [$uses, $params] = self::uses($owner, $viewer, $blacklist);
                $q = ['SELECT COUNT(*) AS n FROM media m WHERE m.owner = :owner AND m.status = \'ready\' AND m.kind NOT IN (\'avatar\', \'reaction\') AND EXISTS ('.$uses.')', $params];
            }
            $o = Db::query($q, Db::FETCH_OBJ);

            return $o ? (int) $o->n : 0;
        }, 300);
    }

    /** Whether the media host's table is there: the site may run without it (nerdzeu/nerdz-media creates it). */
    private static function hasTable(): bool
    {
        $t = Db::query(["SELECT to_regclass('public.media') IS NOT NULL AS ok", []], Db::FETCH_OBJ);

        return $t && $t->ok;
    }

    /**
     * Where $owner used the file m.id (the outer query's media m), among what $viewer can read:
     * the posts and comments (t, pid, "to", grp), and the query's parameters.
     *
     * @param int[] $blacklist
     *
     * @return array{0: string, 1: array<string, int|string>}
     */
    private static function uses(int $owner, int $viewer, array $blacklist): array
    {
        $blist = implode(',', array_map(intval(...), $blacklist));
        $board = $blist === '' ? '' : ' AND p."to" NOT IN ('.$blist.')';
        if ($viewer <= 0) {
            $board .= ' AND p."to" NOT IN (SELECT counter FROM users WHERE private IS TRUE)';
        }
        $project = ' AND p."to" IN (SELECT g.counter FROM groups g WHERE '.($viewer <= 0
            ? 'g.visible IS TRUE AND g.private IS FALSE'
            : 'g.visible IS TRUE OR g.counter IN (SELECT "to" FROM groups_members WHERE "from" = :viewer
                UNION ALL SELECT "to" FROM groups_owners WHERE "from" = :viewer)').')';
        // the file's address in a message, as N.media writes it (its thumbnail and poster too);
        // the posts' and comments' trigram indexes find it
        $used = "LIKE :base || '/' || m.id || '.%'";

        $uses = 'SELECT p."time" AS t, p.pid, p."to", false AS grp FROM posts p
                WHERE p."from" = :owner AND p.message '.$used.$board.'
            UNION ALL
            SELECT c."time", p.pid, p."to", false FROM comments c JOIN posts p ON p.hpid = c.hpid
                WHERE c."from" = :owner AND c.message '.$used.$board.'
            UNION ALL
            SELECT p."time", p.pid, p."to", true FROM groups_posts p
                WHERE p."from" = :owner AND p.message '.$used.$project.'
            UNION ALL
            SELECT c."time", p.pid, p."to", true FROM groups_comments c JOIN groups_posts p ON p.hpid = c.hpid
                WHERE c."from" = :owner AND c.message '.$used.$project;

        $params = [':owner' => $owner, ':base' => '%'.addcslashes(self::url(), '%_\\')];
        if ($viewer > 0) {
            $params[':viewer'] = $viewer;
        }

        return [$uses, $params];
    }

    /** The address of the post a file of publicList() was last used in. */
    public static function postLink(object $row): string
    {
        return '/'.($row->grp ? Utils::projectLink($row->dest) : Utils::userLink($row->dest)).$row->pid;
    }
}
