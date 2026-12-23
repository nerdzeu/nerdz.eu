<?php

/*
 * Announces the versions that a deploy brings: each version of CHANGELOG.md that the previous
 * one (the file given) does not have, oldest first, is a news post in the project
 * Config\ANNOUNCE_PROJECT, by Config\ANNOUNCE_USER (CHANGELOG.md says how a version is written).
 * tools/deploy.sh runs it in the php container, after the smoke test:
 *
 *   php tools/announce.php [--dry-run] <the CHANGELOG.md of before, or a missing file>
 *
 * --dry-run prints the posts instead. Without ANNOUNCE_PROJECT or ANNOUNCE_USER it announces
 * nothing. Exit 0 when every announcement went (or there was none), 1 otherwise.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$args = array_slice($argv, 1);
$dry = in_array('--dry-run', $args, true);
$args = array_values(array_diff($args, ['--dry-run']));
if (count($args) !== 1) {
    fwrite(STDERR, "usage: php tools/announce.php [--dry-run] <CHANGELOG.md before the deploy>\n");
    exit(2);
}

$_SERVER['DOCUMENT_ROOT'] = dirname(__DIR__);
$_SERVER['HTTP_HOST'] ??= 'www.nerdz.eu';
$_SERVER['REMOTE_ADDR'] ??= '127.0.0.1';
ob_start(); // the session's cookies of the autoloader: nothing to send in a shell
require_once dirname(__DIR__).'/class/Autoload.class.php';
ob_end_clean();

use NERDZ\Core\Changelog;
use NERDZ\Core\Config;
use NERDZ\Core\Messages;
use NERDZ\Core\User;

try {
    $after = Changelog::parse((string) file_get_contents(dirname(__DIR__).'/CHANGELOG.md'));
    $before = is_readable($args[0]) ? Changelog::parse((string) file_get_contents($args[0])) : [];
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, 'announce: CHANGELOG.md: '.$e->getMessage()."\n");
    exit(1);
}

$versions = Changelog::added($after, $before);
if ($versions === []) {
    echo "announce: no new version\n";
    exit(0);
}

$project = (int) Config\ANNOUNCE_PROJECT;
$author = (string) Config\ANNOUNCE_USER;
if (!$dry && ($project <= 0 || $author === '')) {
    echo 'announce: '.implode(', ', $versions)." not announced (ANNOUNCE_PROJECT and ANNOUNCE_USER are not set)\n";
    exit(0);
}

$id = $author === '' ? 0 : (int) new User()->getId($author);
if (!$dry && $id <= 0) {
    fwrite(STDERR, "announce: ANNOUNCE_USER {$author} does not exist\n");
    exit(1);
}

$failed = false;
foreach ($versions as $version) {
    $message = Changelog::announcement($version, $after[$version]);
    if ($dry) {
        echo "---- {$version}, in project {$project} by {$author} (dry run)\n{$message}\n";

        continue;
    }
    // Messages::add writes as the user of the session
    $_SESSION['id'] = $id;
    $result = new Messages()->add($project, $message, ['project' => true, 'news' => true, 'language' => 'it']);
    if ($result === \NERDZ\Core\Db::NO_ERRSTR) {
        echo "announce: {$version} posted in project {$project} by {$author}\n";
    } else {
        fwrite(STDERR, "announce: {$version} not posted: {$result}\n");
        $failed = true;
    }
}

exit($failed ? 1 : 0);
