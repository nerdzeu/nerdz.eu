<?php

namespace NERDZ\Core\Tests;

/**
 * The site's own classes, for the tests of code that reads the configuration (Config,
 * System, Utils, Messages): class/Autoload.class.php loaded with a document root of
 * its own, a temporary directory with a test config.json (config.json.sample with
 * test hosts and keys), links to the repository's class/, static/ and tpl/ and a data/
 * of links to the repository's files.
 * No database: what needs one is not tested here.
 */
final class Site
{
    public const string HOST = 'nerdz.test';
    public const string STATIC_HOST = 'static.nerdz.test';
    public const string MEDIA_HOST = 'media.nerdz.test';
    // the files of the media host (nerdzeu/nerdz-media)
    public const string MEDIA_URL = 'https://i.nerdz.test';
    public const string CAMO_KEY = 'camo-test-key';

    private static ?string $root = null;

    /**
     * @param array<string, string> $overrides values of config.json in place of the test ones:
     *                                      the converter of the messages (tools/markdown/run.php)
     *                                      boots with the hosts of production
     */
    public static function boot(array $overrides = []): void
    {
        if (self::$root !== null) {
            return;
        }
        $repo = dirname(__DIR__);
        $root = sys_get_temp_dir().'/nerdz-tests-'.getmypid();
        if (!is_dir($root)) {
            mkdir($root, 0o700, true);
        }
        foreach (['class', 'static', 'tpl'] as $dir) {
            if (!file_exists("{$root}/{$dir}")) {
                symlink("{$repo}/{$dir}", "{$root}/{$dir}");
            }
        }
        // data/ is a directory of links: what the site writes there (error.log,
        // System::dumpError) stays in the test's directory, not the repository
        if (!is_dir("{$root}/data")) {
            mkdir("{$root}/data", 0o700);
        }
        foreach (scandir("{$repo}/data") as $entry) {
            if ($entry !== '.' && $entry !== '..' && $entry !== 'error.log' && !file_exists("{$root}/data/{$entry}")) {
                symlink("{$repo}/data/{$entry}", "{$root}/data/{$entry}");
            }
        }
        $config = json_decode((string) file_get_contents("{$repo}/config.json.sample"), true, flags: JSON_THROW_ON_ERROR);
        $config = array_merge($config, [
            'SITE_HOST' => self::HOST,
            'STATIC_HOST' => self::STATIC_HOST,
            'MEDIA_HOST' => self::MEDIA_HOST,
            'MEDIA_URL' => self::MEDIA_URL,
            'MOBILE_HOST' => 'mobile.'.self::HOST,
            'CAMO_KEY' => self::CAMO_KEY,
        ], $overrides);
        file_put_contents("{$root}/config.json", json_encode($config, JSON_THROW_ON_ERROR));

        $_SERVER['DOCUMENT_ROOT'] = $root;
        $_SERVER['HTTP_HOST'] = $overrides['SITE_HOST'] ?? self::HOST;
        $_SERVER['REQUEST_URI'] = '/';
        // Autoload starts a session and sets its cookie: in the CLI, with no output yet
        // (PHPUnit runs the bootstrap first), that is quiet
        require_once "{$root}/class/Autoload.class.php";

        register_shutdown_function(static function () use ($root): void {
            @unlink("{$root}/config.json");
            foreach (['class', 'static', 'tpl'] as $dir) {
                @unlink("{$root}/{$dir}");
            }
            foreach (scandir("{$root}/data") ?: [] as $entry) {
                if ($entry !== '.' && $entry !== '..') {
                    @unlink("{$root}/data/{$entry}");
                }
            }
            @rmdir("{$root}/data");
            @rmdir($root);
        });
        self::$root = $root;
    }
}
