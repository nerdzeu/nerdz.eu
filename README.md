NERDZ
=====
*A mix between a Social Network and a forum*


This is the code repository for the PHP part of [nerdz.eu](http://www.nerdz.eu).

About
=====
Nerdz is a mix between a forum and a social network. To understand what NERDZ really is, the easy way is to go on [nerdz.eu](http://www.nerdz.eu) and enjoy the experience.

Contributing
============
You're welcome to contribute via pull request.

Before you send a pull request, you probably want to setup your local version of nerdz, so you can run your changes on a test server before requesting a pull. To do that, just use docker.

https://github.com/nerdzeu/docker

Checks
------
Every push and pull request runs the checks in `.github/workflows/php.yml`, on PHP 8.6 (the version production runs) with the extensions the site needs. Run the same checks locally, in the same Docker image, before opening a pull request:

```sh
tools/ci.sh            # composer install, then composer ci
tools/ci.sh cs-fix     # any other composer script
```

`tools/ci.sh` builds `tools/Dockerfile` (PHP 8.6 with apcu, gd, mbstring and pdo_pgsql). With PHP 8.6 and those extensions installed, `composer install && composer ci` works too.

`composer ci` runs, in order:

| Script             | Tool                                                                                   | What it checks                                    |
|--------------------|----------------------------------------------------------------------------------------|---------------------------------------------------|
| `validate`/`audit` | Composer                                                                               | `composer.json` is valid and in sync with `composer.lock`; no locked dependency has a known vulnerability |
| `composer lint`    | [PHP Parallel Lint](https://github.com/php-parallel-lint/PHP-Parallel-Lint)            | Syntax errors                                     |
| `composer cs`      | [PHP CS Fixer](https://github.com/PHP-CS-Fixer/PHP-CS-Fixer)                           | PSR-12 coding style; `composer cs-fix` fixes it   |
| `composer rector`  | [Rector](https://getrector.com)                                                        | The code uses the PHP features up to 8.6 that Rector knows; `composer rector-fix` rewrites it |
| `composer complexity` | [PHP_CodeSniffer](https://github.com/PHPCSStandards/PHP_CodeSniffer)                | Functions with a cyclomatic complexity over 15    |
| `composer analyse` | [PHPStan](https://phpstan.org) (level 8, with deprecation rules)                       | Type errors, unchecked null and false, undefined variables and methods, dead code. The old errors are in `phpstan-baseline.neon`: `composer analyse-baseline` writes it again after fixing some |
| `composer deps`    | [composer-dependency-analyser](https://github.com/shipmonk-rnd/composer-dependency-analyser) | Unused, missing and shadow dependencies      |

Files that a script `require`s into its own scope (`pages/*`) declare the variables they expect with `@var` tags, so PHPStan can check them.

Dependencies
------------
`composer.lock` is committed: it pins the exact version of every dependency, so every server and the CI install the same code, and it is the list to audit (`composer audit --locked`). `config.platform.php` in `composer.json` makes Composer resolve for PHP 8.6, the version production runs, so the lock always installs there even when it is updated on a newer PHP.

To change a dependency, run `tools/ci.sh -- update <package>` (or `composer update <package>` on PHP 8.6) and commit `composer.lock` with `composer.json`. On a server, `composer install` installs exactly what the lock says.
