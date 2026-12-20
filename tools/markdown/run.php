<?php

/*
 * The migration from BBCode to Markdown, on a copy of the database: converts every
 * message and stores the result in md_migration, without touching the messages.
 *
 *   php tools/markdown/run.php --dsn='pgsql:host=127.0.0.1;port=55432;dbname=nerdz' \
 *       --user=postgres --password=… [--workers=4 --worker=0] [--table=posts] [--limit=N]
 *
 * md_migration(tbl, col, id, status, markdown, old, new, error): status is 'same' (the
 * Markdown renders as the BBCode did), 'escaped' (it does with every punctuation
 * character escaped), 'different' (it does not: old and new say how) or 'error'.
 */

$o = getopt('', ['dsn:', 'user:', 'password:', 'workers:', 'worker:', 'table:', 'limit:', 'site-host:', 'static-host:', 'media-host:']);

// the site without its database, with the hosts of production: the old renderer writes them
// in the HTML the Markdown is read from (images of the site, the image of an invalid one)
require dirname(__DIR__, 2).'/class/vendor/autoload.php';
require dirname(__DIR__, 2).'/tests/Site.php';
$site = $o['site-host'] ?? 'www.nerdz.eu';
NERDZ\Core\Tests\Site::boot([
    'SITE_HOST' => $site,
    'STATIC_HOST' => $o['static-host'] ?? 'static.nerdz.eu',
    'MEDIA_HOST' => $o['media-host'] ?? 'media.nerdz.eu',
    'MOBILE_HOST' => 'mobile.'.preg_replace('#^www\.#', '', $site),
]);
require __DIR__.'/Legacy.php';
require __DIR__.'/Reader.php';
require __DIR__.'/BbcodeToMarkdown.php';

use NERDZ\Tools\Markdown\BbcodeToMarkdown;

const TARGETS = [
    ['posts', 'hpid', 'message'],
    ['comments', 'hcid', 'message'],
    ['groups_posts', 'hpid', 'message'],
    ['groups_comments', 'hcid', 'message'],
    ['pms', 'pmid', 'message'],
    ['posts_revisions', 'counter', 'message'],
    ['comments_revisions', 'counter', 'message'],
    ['groups_posts_revisions', 'counter', 'message'],
    ['groups_comments_revisions', 'counter', 'message'],
    ['profiles', 'counter', 'biography'],
    ['groups', 'counter', 'description'],
    ['groups', 'counter', 'goal'],
];

$pdo = new PDO($o['dsn'], $o['user'] ?? 'postgres', $o['password'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$workers = (int) ($o['workers'] ?? 1);
$worker = (int) ($o['worker'] ?? 0);
$limit = isset($o['limit']) ? ' LIMIT '.(int) $o['limit'] : '';

// source: the md5 of the text converted, that apply.sql checks is still the text stored
// the workers start together: CREATE TABLE IF NOT EXISTS is no lock, two of them creating it
// at once fail on its type ("duplicate key ... pg_type")
$pdo->query("SELECT pg_advisory_lock(hashtext('md_migration'))");
$pdo->exec('CREATE TABLE IF NOT EXISTS md_migration (tbl text, col text, id bigint, status text, markdown text, old text, new text, error text, source text, PRIMARY KEY (tbl, col, id))');
$pdo->exec('ALTER TABLE md_migration ADD COLUMN IF NOT EXISTS source text');
$pdo->query("SELECT pg_advisory_unlock(hashtext('md_migration'))");
// a message stored with bytes that are not UTF-8: the report is text all the same
$scrub = static fn (?string $s): ?string => $s === null ? null : mb_scrub($s, 'UTF-8');
$insert = $pdo->prepare('INSERT INTO md_migration (tbl, col, id, status, markdown, old, new, error, source) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT (tbl, col, id) DO UPDATE SET status = EXCLUDED.status, markdown = EXCLUDED.markdown, old = EXCLUDED.old, new = EXCLUDED.new, error = EXCLUDED.error, source = EXCLUDED.source');
$converter = new BbcodeToMarkdown();

foreach (TARGETS as [$table, $key, $column]) {
    if (isset($o['table']) && $o['table'] !== $table) {
        continue;
    }
    $rows = $pdo->query("SELECT {$key} AS id, {$column} AS text FROM {$table} WHERE {$column} IS NOT NULL AND {$column} <> '' AND {$key} % {$workers} = {$worker} ORDER BY {$key}{$limit}");
    $counts = [];
    $pdo->beginTransaction();
    $n = 0;
    $started = microtime(true);
    foreach ($rows as $row) {
        try {
            $r = $converter->convert($row['text']);
            $insert->execute([$table, $column, $row['id'], $r['status'], $r['markdown'], $scrub($r['status'] !== 'same' ? $r['old'] : null), $scrub($r['status'] !== 'same' ? $r['new'] : null), null, md5($row['text'])]);
            $status = $r['status'];
        } catch (Throwable $e) {
            $insert->execute([$table, $column, $row['id'], 'error', null, null, null, $e::class.': '.$e->getMessage(), md5($row['text'])]);
            $status = 'error';
        }
        $counts[$status] = ($counts[$status] ?? 0) + 1;
        if (++$n % 2000 === 0) {
            $pdo->commit();
            $pdo->beginTransaction();
        }
    }
    $pdo->commit();
    ksort($counts);
    printf("%s.%s: %d rows in %.1fs %s\n", $table, $column, $n, microtime(true) - $started, json_encode($counts));
}
