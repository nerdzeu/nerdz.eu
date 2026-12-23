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
 * file has <id>.thumb.webp; an id is 7 letters and digits.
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
        // the site may run without the media host's table (nerdzeu/nerdz-media creates it)
        $t = Db::query(["SELECT to_regclass('public.media') IS NOT NULL AS ok", []], Db::FETCH_OBJ);
        if (!$t || !$t->ok) {
            return [[], false];
        }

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

        $query = 'SELECT m.id, m.kind, m.width, m.height, m.duration, EXTRACT(EPOCH FROM m.created_at) AS created,
                u.pid, u.grp, COALESCE(uu.username, gg.name) AS dest
            FROM media m
            CROSS JOIN LATERAL (
                SELECT * FROM (
                    SELECT p."time" AS t, p.pid, p."to", false AS grp FROM posts p
                        WHERE p."from" = :owner AND p.message '.$used.$board.'
                    UNION ALL
                    SELECT c."time", p.pid, p."to", false FROM comments c JOIN posts p ON p.hpid = c.hpid
                        WHERE c."from" = :owner AND c.message '.$used.$board.'
                    UNION ALL
                    SELECT p."time", p.pid, p."to", true FROM groups_posts p
                        WHERE p."from" = :owner AND p.message '.$used.$project.'
                    UNION ALL
                    SELECT c."time", p.pid, p."to", true FROM groups_comments c JOIN groups_posts p ON p.hpid = c.hpid
                        WHERE c."from" = :owner AND c.message '.$used.$project.'
                ) x ORDER BY t DESC LIMIT 1
            ) u
            LEFT JOIN users uu ON NOT u.grp AND uu.counter = u."to"
            LEFT JOIN groups gg ON u.grp AND gg.counter = u."to"
            WHERE m.owner = :owner AND m.status = \'ready\''.
            ($older !== '' ? ' AND (m.created_at, m.id) < (SELECT created_at, id FROM media WHERE id = :older)' : '').
            ' ORDER BY m.created_at DESC, m.id DESC LIMIT '.($limit + 1);

        $params = [':owner' => $owner, ':base' => '%'.addcslashes(self::url(), '%_\\')];
        if ($viewer > 0) {
            $params[':viewer'] = $viewer;
        }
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

    /** The address of the post a file of publicList() was last used in. */
    public static function postLink(object $row): string
    {
        return '/'.($row->grp ? Utils::projectLink($row->dest) : Utils::userLink($row->dest)).$row->pid;
    }
}
