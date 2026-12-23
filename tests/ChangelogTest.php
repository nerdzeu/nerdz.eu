<?php

namespace NERDZ\Core\Tests;

use NERDZ\Core\Changelog;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// CHANGELOG.md, its announcements, and the version production runs (data/version.json)
final class ChangelogTest extends TestCase
{
    private const string SAMPLE = "# Changelog\n\nintro\n\n## Unreleased\n\n- not yet\n\n"
        ."## 1.1.0 - 2026-12-30\n\n### Italiano\n\n- nuovo\n- altro\n\n### English\n\n- new\n- other\n\n"
        ."## 1.0.0 - 2026-12-23\n\n### Italiano\n\n- primo\n\n### English\n\n- first\n";

    public function testParse(): void
    {
        $v = Changelog::parse(self::SAMPLE);
        $this->assertSame(['1.1.0', '1.0.0'], array_keys($v));
        $this->assertSame(['date' => '2026-12-30', 'it' => "- nuovo\n- altro", 'en' => "- new\n- other"], $v['1.1.0']);
        $this->assertSame('1.1.0', Changelog::latest($v));
        $this->assertSame('', Changelog::latest(Changelog::parse("# Changelog\n\n## Unreleased\n\n- soon\n")));
    }

    public function testTheChangelogOfTheRepositoryIsValid(): void
    {
        $v = Changelog::parse((string) file_get_contents(dirname(__DIR__).'/CHANGELOG.md'));
        $this->assertNotSame('', Changelog::latest($v));
    }

    public static function malformed(): array
    {
        return [
            'no date' => ["## 1.0.0\n\n### Italiano\n\n- a\n\n### English\n\n- b\n"],
            'not semver' => ["## 1.0 - 2026-12-23\n\n### Italiano\n\n- a\n\n### English\n\n- b\n"],
            'no English' => ["## 1.0.0 - 2026-12-23\n\n### Italiano\n\n- a\n"],
            'an empty section' => ["## 1.0.0 - 2026-12-23\n\n### Italiano\n\n### English\n\n- b\n"],
            'another section' => ["## 1.0.0 - 2026-12-23\n\n### Deutsch\n\n- a\n"],
            'oldest first' => ["## 1.0.0 - 2026-12-23\n\n### Italiano\n\n- a\n\n### English\n\n- b\n\n## 1.1.0 - 2026-12-30\n\n### Italiano\n\n- a\n\n### English\n\n- b\n"],
            'twice' => ["## 1.0.0 - 2026-12-23\n\n### Italiano\n\n- a\n\n### English\n\n- b\n\n## 1.0.0 - 2026-12-23\n\n### Italiano\n\n- a\n\n### English\n\n- b\n"],
            'Unreleased after a version' => ["## 1.0.0 - 2026-12-23\n\n### Italiano\n\n- a\n\n### English\n\n- b\n\n## Unreleased\n"],
        ];
    }

    #[DataProvider('malformed')]
    public function testMalformed(string $markdown): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Changelog::parse($markdown);
    }

    public function testWhatADeployBrings(): void
    {
        $after = Changelog::parse(self::SAMPLE);
        $this->assertSame(['1.0.0', '1.1.0'], Changelog::added($after, []), 'the first deploy: all, oldest first');
        $before = Changelog::parse("## 1.0.0 - 2026-12-23\n\n### Italiano\n\n- primo\n\n### English\n\n- first\n");
        $this->assertSame(['1.1.0'], Changelog::added($after, $before));
        $this->assertSame([], Changelog::added($after, $after), 'the same versions: nothing');
    }

    public function testAnnouncement(): void
    {
        $v = Changelog::parse(self::SAMPLE);
        $this->assertSame(
            "**NERDZ 1.1.0**\n\n- nuovo\n- altro\n\n---\n\n- new\n- other\n\n"
            .'[v1.1.0](https://github.com/nerdzeu/nerdz.eu/releases/tag/v1.1.0) · [changelog](https://github.com/nerdzeu/nerdz.eu/blob/master/CHANGELOG.md)',
            Changelog::announcement('1.1.0', $v['1.1.0'])
        );
    }

    public function testWhatProductionRuns(): void
    {
        $root = sys_get_temp_dir().'/nerdz-changelog-'.bin2hex(random_bytes(4));
        mkdir("{$root}/data", 0o700, true);
        try {
            $this->assertNull(Changelog::deployed($root));
            $this->assertSame([], Changelog::templateValues($root));

            $commit = str_repeat('ab12', 10);
            file_put_contents("{$root}/data/version.json", json_encode(['version' => '1.0.0', 'commit' => $commit]));
            $this->assertSame(['version' => '1.0.0', 'commit' => $commit], Changelog::deployed($root));
            $this->assertSame([
                'version_n' => '1.0.0',
                'versionurl_n' => 'https://github.com/nerdzeu/nerdz.eu/releases/tag/v1.0.0',
                'commit_n' => 'ab12ab1',
                'commiturl_n' => 'https://github.com/nerdzeu/nerdz.eu/commit/'.$commit,
            ], Changelog::templateValues($root));

            // before the first version: the commit only
            file_put_contents("{$root}/data/version.json", json_encode(['version' => '', 'commit' => $commit]));
            $this->assertSame('', Changelog::templateValues($root)['version_n']);

            // what is not a commit is not shown
            file_put_contents("{$root}/data/version.json", json_encode(['version' => '1.0.0', 'commit' => '<script>']));
            $this->assertNull(Changelog::deployed($root));
        } finally {
            @unlink("{$root}/data/version.json");
            @rmdir("{$root}/data");
            @rmdir($root);
        }
    }
}
