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

require_once __DIR__.'/Autoload.class.php';

/**
 * The versions of nerdz.eu: CHANGELOG.md, and what production runs (data/version.json, written by
 * tools/deploy.sh). A version of CHANGELOG.md is
 *
 *     ## 1.2.0 - 2026-12-23
 *
 *     ### Italiano
 *
 *     - ...
 *
 *     ### English
 *
 *     - ...
 *
 * newest first, after "## Unreleased" (what master has and no version yet). A version tags the
 * repository (vX.Y.Z, .github/workflows/tag.yml) and, once deployed, is announced in the project
 * Config\ANNOUNCE_PROJECT by Config\ANNOUNCE_USER (tools/announce.php).
 */
final class Changelog
{
    public const string REPOSITORY = 'https://github.com/nerdzeu/nerdz.eu';

    /**
     * The versions of a CHANGELOG.md, newest first: version => [date, it, en], the texts as written.
     *
     * @return array<string, array{date: string, it: string, en: string}>
     *
     * @throws \InvalidArgumentException when it is not written as above
     */
    public static function parse(string $markdown): array
    {
        $versions = [];
        $version = null;
        $section = null;
        foreach (preg_split('/\R/', $markdown) as $n => $line) {
            if (str_starts_with($line, '## ')) {
                $section = null;
                $heading = trim(substr($line, 3));
                if (strcasecmp($heading, 'Unreleased') === 0) {
                    if ($versions !== [] || $version !== null) {
                        throw new \InvalidArgumentException('line '.($n + 1).': Unreleased comes before the versions');
                    }
                    $version = '';

                    continue;
                }
                if (!preg_match('/^(\d+\.\d+\.\d+) - (\d{4}-\d{2}-\d{2})$/', $heading, $m) || strtotime($m[2]) === false) {
                    throw new \InvalidArgumentException('line '.($n + 1).': a version is "## X.Y.Z - YYYY-MM-DD", not "'.$heading.'"');
                }
                if (isset($versions[$m[1]])) {
                    throw new \InvalidArgumentException('line '.($n + 1).": {$m[1]} twice");
                }
                $last = array_key_last($versions);
                if ($last !== null && version_compare($m[1], (string) $last, '>=')) {
                    throw new \InvalidArgumentException('line '.($n + 1).": {$m[1]} after {$last}: the newest version comes first");
                }
                $version = $m[1];
                $versions[$version] = ['date' => $m[2], 'it' => '', 'en' => ''];

                continue;
            }
            if (str_starts_with($line, '### ')) {
                $name = strtolower(trim(substr($line, 4)));
                $section = match ($name) {
                    'italiano' => 'it',
                    'english' => 'en',
                    default => throw new \InvalidArgumentException('line '.($n + 1).': the sections are "### Italiano" and "### English"'),
                };

                continue;
            }
            if ($version !== null && $version !== '' && $section !== null) {
                $versions[$version][$section] .= $line."\n";
            }
        }

        foreach ($versions as $v => &$release) {
            $release['it'] = trim($release['it']);
            $release['en'] = trim($release['en']);
            if ($release['it'] === '' || $release['en'] === '') {
                throw new \InvalidArgumentException("{$v}: it needs both the Italiano and the English section");
            }
        }

        return $versions;
    }

    /** The newest version, '' when there is none. */
    public static function latest(array $versions): string
    {
        return (string) (array_key_first($versions) ?? '');
    }

    /**
     * The versions of $after that $before does not have, oldest first: what a deploy brings.
     *
     * @return list<string>
     */
    public static function added(array $after, array $before): array
    {
        return array_reverse(array_values(array_map(strval(...), array_diff(array_keys($after), array_keys($before)))));
    }

    /** The announcement of a version: Markdown, Italian then English. */
    public static function announcement(string $version, array $release): string
    {
        $tag = self::REPOSITORY.'/releases/tag/v'.$version;

        return "**NERDZ {$version}**\n\n"
            ."{$release['it']}\n\n"
            ."---\n\n"
            ."{$release['en']}\n\n"
            ."[v{$version}]({$tag}) · [changelog](".self::REPOSITORY.'/blob/master/CHANGELOG.md)';
    }

    /**
     * What production runs, as tools/deploy.sh wrote it: version ('' before the first one) and
     * commit; null without the file (a checkout that was not deployed).
     *
     * @return array{version: string, commit: string}|null
     */
    public static function deployed(?string $root = null): ?array
    {
        $file = ($root ?? $_SERVER['DOCUMENT_ROOT']).'/data/version.json';
        $data = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($data) || !is_string($data['commit'] ?? null) || !preg_match('/^[0-9a-f]{7,40}$/', $data['commit'])) {
            return null;
        }
        $version = is_string($data['version'] ?? null) && preg_match('/^\d+\.\d+\.\d+$/', $data['version']) ? $data['version'] : '';

        return ['version' => $version, 'commit' => $data['commit']];
    }

    /**
     * The template values of what production runs, for the footer: version_n (and versionurl_n,
     * its tag), commit_n (short) and commiturl_n; empty without data/version.json.
     *
     * @return array<string, string>
     */
    public static function templateValues(?string $root = null): array
    {
        $d = self::deployed($root);
        if ($d === null) {
            return [];
        }

        return [
            'version_n' => $d['version'],
            'versionurl_n' => $d['version'] === '' ? '' : self::REPOSITORY.'/releases/tag/v'.$d['version'],
            'commit_n' => substr($d['commit'], 0, 7),
            'commiturl_n' => self::REPOSITORY.'/commit/'.$d['commit'],
        ];
    }
}
