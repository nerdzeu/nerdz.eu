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

use League\CommonMark\GithubFlavoredMarkdownConverter;

require_once __DIR__.'/vendor/autoload.php';
require_once __DIR__.'/Autoload.class.php';

/**
 * The announcements emailed to every user (tools/mailing.php), in the tables of migration 011
 * of the API: mailings, mailing_deliveries (one row for each user a mailing went to; its bounce
 * in the columns of migration 018) and mailing_optouts (the users who unsubscribed).
 *
 * A mailing has a subject and a Markdown body in Italian and in English: a user whose language
 * is Italian gets the Italian one, any other the English one. Each email carries its own
 * unsubscribe link, /unsubscribe.php?tok=<token>&id=<delivery> (LinkToken), and the headers of
 * the one-click unsubscribe (RFC 8058), that post to /pages/unsubscribe.json.php.
 */
final class Mailing
{
    public const array LANGUAGES = ['it', 'en'];

    public const string SENDING = 'sending';
    public const string SENT = 'sent';
    public const string FAILED = 'failed';

    /** The footer of every email: {username}, {site} and {link} (the unsubscribe link). */
    private const array FOOTER = [
        'it' => 'Ricevi questa email perché hai un account su {site} ({username}). Per non ricevere più gli annunci: {link}',
        'en' => 'You are receiving this email because you have an account on {site} ({username}). To stop receiving announcements: {link}',
    ];

    /** The language of the email of a user whose language (users.lang) is $lang. */
    public static function language(string $lang): string
    {
        return $lang === 'it' ? 'it' : 'en';
    }

    /**
     * A new mailing.
     *
     * @param array{it: string, en: string} $subjects
     * @param array{it: string, en: string} $bodies   Markdown
     *
     * @return int|null its id, or null when the query failed
     */
    public static function create(array $subjects, array $bodies): ?int
    {
        $row = Db::query(
            [
                'INSERT INTO mailings(subject_it, subject_en, body_it, body_en)
                VALUES (:subject_it, :subject_en, :body_it, :body_en) RETURNING id',
                [
                    ':subject_it' => $subjects['it'],
                    ':subject_en' => $subjects['en'],
                    ':body_it' => $bodies['it'],
                    ':body_en' => $bodies['en'],
                ],
            ],
            Db::FETCH_OBJ
        );

        return $row ? (int) $row->id : null;
    }

    /** @return object|null id, subject_it, subject_en, body_it, body_en, time */
    public static function get(int $id): ?object
    {
        $row = Db::query(['SELECT * FROM mailings WHERE id = :id', [':id' => $id]], Db::FETCH_OBJ);

        return $row ?: null;
    }

    /** @return list<object> every mailing (id, subject_en, time), the newest first, with its counts of deliveries */
    public static function all(): array
    {
        return Db::query(
            'SELECT m.id, m.subject_en, m."time",
                count(d.id) FILTER (WHERE d.status = \'sent\') AS sent,
                count(d.id) FILTER (WHERE d.status = \'failed\') AS failed,
                count(d.bounce) FILTER (WHERE d.status = \'sent\') AS bounced,
                count(d.id) FILTER (WHERE d.status = \'sending\') AS sending
            FROM mailings m LEFT JOIN mailing_deliveries d ON d.mailing = m.id
            GROUP BY m.id ORDER BY m.id DESC',
            Db::FETCH_OBJ,
            true
        ) ?? [];
    }

    /**
     * The users the mailing has still to go to, the most recently seen first (users.last): not
     * banned, not unsubscribed, and that it didn't reach yet (with $retryFailed, those it
     * failed to reach too). Never an address that bounced, in any mailing. One account for each address (its most recently seen): the emails
     * are compared in lower case.
     *
     * @param string|null $activeSince only the users seen since this date (YYYY-MM-DD)
     *
     * @return list<object> counter, username, email (both as stored: escaped for HTML) and lang
     */
    public static function recipients(int $mailing, ?int $limit = null, bool $retryFailed = false, ?string $activeSince = null): array
    {
        $params = [':mailing' => $mailing, ':retry' => $retryFailed ? 'true' : 'false'];
        $since = '';
        if ($activeSince !== null) {
            $since = 'AND u.last >= :since::date';
            $params[':since'] = $activeSince;
        }
        $limitSql = '';
        if ($limit !== null) {
            $limitSql = 'LIMIT :limit';
            $params[':limit'] = $limit;
        }

        return Db::query(
            [
                'SELECT counter, username, email, lang FROM (
                    SELECT DISTINCT ON (lower(u.email)) u.counter, u.username, u.email, u.lang, u.last
                    FROM users u
                    WHERE u.email <> \'\'
                    AND NOT EXISTS (SELECT 1 FROM ban b WHERE b."user" = u.counter)
                    AND NOT EXISTS (SELECT 1 FROM mailing_optouts o WHERE o."user" = u.counter)
                    '.$since.'
                    ORDER BY lower(u.email), u.last DESC
                ) u
                WHERE NOT EXISTS (
                    SELECT 1 FROM mailing_deliveries d
                    WHERE d.mailing = :mailing AND lower(d.email) = lower(u.email)
                    AND (d.status <> \'failed\' OR NOT :retry::boolean)
                )
                AND NOT EXISTS (
                    SELECT 1 FROM mailing_deliveries b
                    WHERE b.bounce IS NOT NULL AND lower(b.email) = lower(u.email)
                )
                ORDER BY u.last DESC, u.counter
                '.$limitSql,
                $params,
            ],
            Db::FETCH_OBJ,
            true
        ) ?? [];
    }

    /**
     * The delivery of the mailing to a user, written before sending (status SENDING), with the
     * token of its unsubscribe link. A delivery that failed is taken again (a new token).
     *
     * @return array{id: int, token: string}|null null when the mailing already went to the
     *                                            user (or is being sent), or the query failed
     */
    public static function claim(int $mailing, int $user, string $email): ?array
    {
        $token = LinkToken::generate();
        $row = Db::query(
            [
                'INSERT INTO mailing_deliveries(mailing, "user", email, token)
                VALUES (:mailing, :user, :email, :token)
                ON CONFLICT (mailing, "user") DO UPDATE
                    SET email = EXCLUDED.email, token = EXCLUDED.token, status = \'sending\', error = NULL,
                        bounce = NULL, bounced_at = NULL,
                        "time" = timezone(\'utc\'::text, now())
                    WHERE mailing_deliveries.status = \'failed\'
                RETURNING id',
                [':mailing' => $mailing, ':user' => $user, ':email' => $email, ':token' => LinkToken::hash($token)],
            ],
            Db::FETCH_OBJ
        );

        return $row ? ['id' => (int) $row->id, 'token' => $token] : null;
    }

    public static function sent(int $delivery, ?string $messageId): void
    {
        Db::query(
            [
                'UPDATE mailing_deliveries SET status = \'sent\', message_id = :message_id, error = NULL WHERE id = :id',
                [':id' => $delivery, ':message_id' => $messageId],
            ]
        );
    }

    public static function failed(int $delivery, string $error): void
    {
        Db::query(
            [
                'UPDATE mailing_deliveries SET status = \'failed\', error = :error WHERE id = :id',
                [':id' => $delivery, ':error' => mb_substr($error, 0, 1000)],
            ]
        );
    }

    /**
     * Writes the suppression list of SES (Mailer::suppressed) on the deliveries: each address on
     * the last email that went to it before SES suppressed it. The addresses no mailing went to
     * are left out, and running it again changes nothing.
     *
     * @param list<array{email: string, reason: string, time: string}> $suppressed
     *
     * @return int|null how many deliveries were not known to have bounced, null when the query failed
     */
    public static function recordBounces(array $suppressed): ?int
    {
        // the addresses are stored escaped for HTML
        $rows = array_map(static fn (array $s): array => [
            'email' => htmlspecialchars($s['email'], ENT_QUOTES, 'UTF-8'),
            'reason' => $s['reason'],
            'time' => $s['time'],
        ], $suppressed);
        // a minute more: the clocks of SES and of the database are not the same
        $row = Db::query(
            [
                'WITH last AS (
                    SELECT DISTINCT ON (lower(d.email)) d.id, s.reason, s."time"
                    FROM mailing_deliveries d
                    JOIN json_to_recordset(:suppressed::json) AS s(email text, reason text, "time" timestamp)
                        ON lower(s.email) = lower(d.email)
                    WHERE d.status <> \'failed\' AND d."time" <= s."time" + INTERVAL \'1 minute\'
                    ORDER BY lower(d.email), d."time" DESC, d.id DESC
                ), recorded AS (
                    UPDATE mailing_deliveries d SET bounce = last.reason, bounced_at = last."time"
                    FROM last WHERE d.id = last.id AND d.bounce IS NULL
                    RETURNING d.id
                )
                SELECT count(*) AS n FROM recorded',
                [':suppressed' => json_encode($rows, JSON_THROW_ON_ERROR)],
            ],
            Db::FETCH_OBJ
        );

        return $row ? (int) $row->n : null;
    }

    /**
     * How many emails of the mailing bounced, or were reported as spam. Not the addresses that failed
     * and were marked by hand as bounced, for no mailing to go to them: nothing was sent.
     */
    public static function bounced(int $mailing): int
    {
        $row = Db::query(
            ['SELECT count(bounce) AS n FROM mailing_deliveries WHERE mailing = :mailing AND status = \'sent\'', [':mailing' => $mailing]],
            Db::FETCH_OBJ
        );

        return $row ? (int) $row->n : 0;
    }

    /**
     * The deliveries of the mailing, by status.
     *
     * @return array{sending: int, sent: int, failed: int}
     */
    public static function counts(int $mailing): array
    {
        $counts = [self::SENDING => 0, self::SENT => 0, self::FAILED => 0];
        $rows = Db::query(
            ['SELECT status, count(*) AS n FROM mailing_deliveries WHERE mailing = :mailing GROUP BY status', [':mailing' => $mailing]],
            Db::FETCH_OBJ,
            true
        ) ?? [];
        foreach ($rows as $row) {
            $counts[$row->status] = (int) $row->n;
        }

        return $counts;
    }

    /**
     * The delivery of an unsubscribe link.
     *
     * @return object|null id and "user" of the delivery, and the username of the user
     */
    public static function findDelivery(mixed $id, mixed $token): ?object
    {
        if (!is_numeric($id) || !is_string($token)) {
            return null;
        }
        $row = Db::query(
            [
                'SELECT d.id, d."user", d.token, u.username
                FROM mailing_deliveries d JOIN users u ON u.counter = d."user"
                WHERE d.id = :id',
                [':id' => (int) $id],
            ],
            Db::FETCH_OBJ
        );
        if (!$row || !LinkToken::matches($token, $row->token)) {
            return null;
        }
        unset($row->token);

        return $row;
    }

    /** Whether the user unsubscribed from the mailings. */
    public static function optedOut(int $user): bool
    {
        return (bool) Db::query(['SELECT 1 FROM mailing_optouts WHERE "user" = :user', [':user' => $user]], Db::FETCH_OBJ);
    }

    /** The user gets the mailings ($subscribed) or not: true when it was saved. */
    public static function subscribe(int $user, bool $subscribed): bool
    {
        $query = $subscribed
            ? 'DELETE FROM mailing_optouts WHERE "user" = :user'
            : 'INSERT INTO mailing_optouts("user") VALUES (:user) ON CONFLICT ("user") DO NOTHING';

        return Db::query([$query, [':user' => $user]], Db::FETCH_ERRSTR) === Db::NO_ERRSTR;
    }

    /** The page of the unsubscribe link of a delivery. */
    public static function unsubscribeUrl(int $delivery, string $token): string
    {
        return LinkToken::url('unsubscribe.php', $delivery, $token);
    }

    /**
     * The headers of the one-click unsubscribe (RFC 8058): the mail clients post
     * "List-Unsubscribe=One-Click" to the URL, with no page to confirm on.
     *
     * @return array<string, string>
     */
    public static function headers(int $delivery, string $token): array
    {
        return [
            'List-Unsubscribe' => '<'.LinkToken::url('pages/unsubscribe.json.php', $delivery, $token).'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ];
    }

    /**
     * The email of a mailing for a user: its subject, its text (the Markdown, as written) and
     * its HTML, both with the footer of the unsubscribe link.
     *
     * @param object $mailing  a row of mailings
     * @param string $username as stored (escaped for HTML)
     *
     * @return array{subject: string, text: string, html: string}
     */
    public static function compose(object $mailing, string $lang, string $username, string $unsubscribeUrl): array
    {
        $lang = self::language($lang);
        $username = html_entity_decode($username, ENT_QUOTES, 'UTF-8');
        $subject = (string) $mailing->{"subject_{$lang}"};
        $markdown = str_replace("\r\n", "\n", (string) $mailing->{"body_{$lang}"});
        $site = (string) Config\SITE_NAME;
        $footer = strtr(self::FOOTER[$lang], ['{site}' => $site, '{username}' => $username, '{link}' => $unsubscribeUrl]);

        $e = static fn (string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
        $link = '<a href="'.$e($unsubscribeUrl).'">'.$e($unsubscribeUrl).'</a>';
        $htmlFooter = strtr($e(self::FOOTER[$lang]), ['{site}' => $e($site), '{username}' => $e($username), '{link}' => $link]);

        $html = '<!DOCTYPE html><html lang="'.$lang.'"><head><meta charset="utf-8"><title>'.$e($subject).'</title></head>'
            .'<body style="margin:0;padding:24px;background:#f4f4f4;font-family:sans-serif;font-size:16px;line-height:1.5;color:#222">'
            .'<div style="max-width:640px;margin:0 auto;padding:24px;background:#fff;border-radius:6px">'
            .self::html($markdown)
            .'<hr style="border:0;border-top:1px solid #ddd;margin:24px 0 12px">'
            .'<p style="font-size:13px;color:#666">'.$htmlFooter.'</p>'
            .'</div></body></html>';

        return [
            'subject' => $subject,
            'text' => rtrim($markdown)."\n\n-- \n".$footer."\n",
            'html' => $html,
        ];
    }

    /** The HTML of a body: GitHub-flavored Markdown, any HTML in it escaped, no unsafe links. */
    public static function html(string $markdown): string
    {
        static $converter = null;
        $converter ??= new GithubFlavoredMarkdownConverter([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
        ]);

        return $converter->convert($markdown)->getContent();
    }
}
