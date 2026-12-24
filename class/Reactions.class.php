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
 * The reactions to the posts, the comments and the private messages: small animations, a basic set and the ones the users
 * upload to the media host (nerdzeu/nerdz-media, PUT /v1/media/reactions/<name>), for everyone.
 * reaction_images lists them; reactions, comment_reactions, their groups_ sisters and pm_reactions say who reacted to what, and their trigger refuses what is not allowed
 * (nerdz-api, db/migrations/013_reactions.sql). Each is <media>.webp on Media::url(), with a still,
 * <media>.thumb.webp. Without the media host (Config\MEDIA_URL) there are no reactions.
 *
 * bar() is the HTML the templates show, {$reactions_n}; N.reactions (static/js/jclass.js) makes it work.
 */
final readonly class Reactions
{
    /** The kinds of messages. */
    public const string POST = 'post';
    public const string COMMENT = 'comment';
    public const string PM = 'pm';

    /** How many users the tooltip of a reaction names. */
    private const int NAMES = 10;

    public function __construct(private User $user)
    {
    }

    /**
     * The files of the reactions, by name: read once for the page, when a message has a :name:.
     *
     * @param array<array-key, string>|null $set in place of the ones of the database (the tests)
     *
     * @return array<array-key, string>
     */
    public static function files(?array $set = null): array
    {
        static $files = null;
        if ($set !== null) {
            $files = $set;
        }

        return $files ??= array_column(Db::query('SELECT name, media FROM reaction_images', Db::FETCH_OBJ, true) ?: [], 'media', 'name');
    }

    /** The image of the reaction $name inside a message (Markdown\Reaction), null when there is none. */
    public static function inline(string $name): ?string
    {
        if (!self::enabled() || !isset(self::files()[$name])) {
            return null;
        }
        $url = self::escape(Media::url().'/'.self::files()[$name]);

        return '<picture><source media="(prefers-reduced-motion: reduce)" srcset="'.$url.'.thumb.webp">'
            .'<img class="reaction-inline" src="'.$url.'.webp" alt=":'.$name.':" title=":'.$name.':" loading="lazy"></picture>';
    }

    public static function enabled(): bool
    {
        return Media::url() !== '';
    }

    /**
     * The table of the reactions to a message of $kind, for a post or a comment also of a project,
     * and the column that names the message.
     *
     * @return array{0: string, 1: string}
     */
    private static function table(string $kind, bool $project): array
    {
        $groups = $project ? 'groups_' : '';

        return match ($kind) {
            self::PM => ['pm_reactions', 'pmid'],
            self::COMMENT => [$groups.'comment_reactions', 'hcid'],
            default => [$groups.'reactions', 'hpid'],
        };
    }

    /** The reactions to the message $id, and the button to add one: '' when there is nothing to show. */
    public function bar(int $id, string $kind, bool $project = false): string
    {
        if (!self::enabled()) {
            return '';
        }
        [$table, $key] = self::table($kind, $project);
        $me = $this->user->isLogged() ? (int) $_SESSION['id'] : 0;
        $rows = Db::query(
            [
                'SELECT i.name, i.media, COUNT(*) AS n, BOOL_OR(r."from" = :me) AS mine,
                    ARRAY_TO_JSON((ARRAY_AGG(u.username ORDER BY r.counter))[1:'.self::NAMES.']) AS names
                FROM "'.$table.'" r
                JOIN reaction_images i ON i.id = r.reaction
                JOIN users u ON u.counter = r."from"
                WHERE r."'.$key.'" = :id GROUP BY i.id ORDER BY MIN(r.counter)',
                [':me' => $me, ':id' => $id],
            ],
            Db::FETCH_OBJ,
            true
        ) ?: [];

        return $this->html($rows, $id, $kind, $project, $me > 0);
    }

    /**
     * @param list<object> $rows the reactions: name, media, n, mine, names (the first users, in JSON)
     */
    public function html(array $rows, int $id, string $kind, bool $project, bool $logged): string
    {
        if ($rows === [] && !$logged) {
            return '';
        }
        $html = '<div class="reactions" data-id="'.$id.'" data-type="'.($kind === self::PM ? 'pm' : ($project ? 'project' : 'profile')).'"'.($kind === self::COMMENT ? ' data-comment="1"' : '').'>';
        foreach ($rows as $row) {
            $names = json_decode((string) $row->names, true) ?: [];
            $title = implode(', ', $names).((int) $row->n > count($names) ? ' '.sprintf($this->user->langText('REACTION_OTHERS'), $row->n - count($names)) : '');
            // no <span>: the templates look for the first one of a message (its revisions)
            $html .= '<button type="button" class="reaction'.($row->mine ? ' mine' : '').'" data-name="'.$row->name.'"'
                .' aria-pressed="'.($row->mine ? 'true' : 'false').'" title=":'.$row->name.': '.self::escape($title).'"'.($logged ? '' : ' disabled').'>'
                .self::image($row->media, $row->name).'<b>'.(int) $row->n.'</b></button>';
        }
        if ($logged) {
            $label = self::escape($this->user->langText('REACTION_ADD'));
            $html .= '<button type="button" class="reaction-add" title="'.$label.'" aria-label="'.$label.'" aria-haspopup="dialog">'
                .'<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">'
                .'<path d="M20.5 11.5A9 9 0 1 1 12.5 3M8 14s1.4 2 3.5 2 3.5-2 3.5-2M8.5 9.5h.01M14.5 9.5h.01M19 2v6M16 5h6"/></svg></button>';
        }

        return $html.'</div>';
    }

    /** The animation, or its still for who asked the system for less motion. */
    private static function image(string $media, string $name): string
    {
        $url = self::escape(Media::url().'/'.$media);

        return '<picture><source media="(prefers-reduced-motion: reduce)" srcset="'.$url.'.thumb.webp">'
            .'<img src="'.$url.'.webp" alt=":'.$name.':" height="20" loading="lazy"></picture>';
    }

    // the usernames are stored escaped
    private static function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8', false);
    }

    /** Whether the reader can read the message $id. */
    public static function canSee(int $id, string $kind, bool $project): bool
    {
        if ($kind === self::PM) {
            return new Pms()->isMine($id);
        }
        $messages = new Messages();

        return $kind === self::COMMENT ? $messages->canSeeComment($id, $project) : $messages->canSeePost($id, $project);
    }

    /**
     * Adds the reaction $name of the logged user to the message, or removes it. What Db::query answers
     * with FETCH_ERRSTR, for Utils::jsonDbResponse.
     */
    public function set(int $id, string $kind, bool $project, string $name, bool $add): mixed
    {
        if (!$this->user->isLogged()) {
            return Utils::$REGISTER_DB_MESSAGE;
        }
        [$table, $key] = self::table($kind, $project);
        $params = [':id' => $id, ':me' => (int) $_SESSION['id'], ':name' => $name];
        if (!$add) {
            return Db::query([
                'DELETE FROM "'.$table.'" WHERE "'.$key.'" = :id AND "from" = :me
                    AND reaction = (SELECT id FROM reaction_images WHERE name = :name)',
                $params,
            ], Db::FETCH_ERRSTR);
        }
        // deleted while the page was open
        if (!Db::query(['SELECT id FROM reaction_images WHERE name = :name', [':name' => $name]], Db::FETCH_OBJ)) {
            return ['error', 'REACTION_GONE'];
        }

        return Db::query([
            'INSERT INTO "'.$table.'" ("'.$key.'", "from", reaction)
                SELECT :id, :me, id FROM reaction_images WHERE name = :name ON CONFLICT DO NOTHING',
            $params,
        ], Db::FETCH_ERRSTR);
    }

    /**
     * What the picker shows the logged user: the reactions (the basic set, then the custom ones),
     * whether they can upload their own, or how many comments they miss, and its strings.
     *
     * @return array{list: list<array{name: string, url: string, still: string, mine: bool}>, upload: bool, hint: string, strings: array<string, string>}
     */
    public function picker(): array
    {
        $me = (int) $_SESSION['id'];
        $list = [];
        foreach (Db::query(
            'SELECT name, media, "from" FROM reaction_images ORDER BY "from" IS NOT NULL, CASE WHEN "from" IS NULL THEN id END, name',
            Db::FETCH_OBJ,
            true
        ) ?: [] as $row) {
            $url = Media::url().'/'.$row->media;
            $list[] = ['name' => $row->name, 'url' => $url.'.webp', 'still' => $url.'.thumb.webp', 'mine' => (int) $row->from === $me];
        }
        $o = Db::query(['SELECT reaction_upload_missing(:me) AS n', [':me' => $me]], Db::FETCH_OBJ);
        $missing = $o ? (int) $o->n : 1;
        $strings = [];
        foreach (['ADD', 'SEARCH', 'NONE', 'UPLOAD', 'NAME', 'NAME_INVALID', 'DELETE'] as $key) {
            $strings[strtolower($key)] = $this->user->langText('REACTION_'.$key);
        }

        return [
            'list' => $list,
            'upload' => $missing === 0 && Media::enabled(),
            'hint' => $missing > 0 ? sprintf($this->user->langText('REACTION_MISSING'), $missing) : '',
            'strings' => $strings,
        ];
    }
}
