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
Every push and pull request runs the checks in `.github/workflows/php.yml`. Run the same checks locally before opening a pull request:

```sh
composer install
composer ci
```

`composer.json` lists the PHP extensions the site needs (apcu, gd, pdo_pgsql, ...). To run the checks on a PHP that lacks some of them, install with `composer install --ignore-platform-req='ext-*'`.

`composer ci` runs, in order:

| Script             | Tool                                                                                   | What it checks                                    |
|--------------------|----------------------------------------------------------------------------------------|---------------------------------------------------|
| `validate`/`audit` | Composer                                                                               | `composer.json` is valid and in sync with `composer.lock`; no locked dependency has a known vulnerability |
| `composer lint`    | [PHP Parallel Lint](https://github.com/php-parallel-lint/PHP-Parallel-Lint)            | Syntax errors                                     |
| `composer cs`      | [PHP CS Fixer](https://github.com/PHP-CS-Fixer/PHP-CS-Fixer)                           | PSR-12 coding style; `composer cs-fix` fixes it   |
| `composer analyse` | [PHPStan](https://phpstan.org) (level 5, with deprecation rules)                       | Type errors, undefined variables and methods, dead code |
| `composer deps`    | [composer-dependency-analyser](https://github.com/shipmonk-rnd/composer-dependency-analyser) | Unused, missing and shadow dependencies      |

Files that a script `require`s into its own scope (`pages/*`) declare the variables they expect with `@var` tags, so PHPStan can check them.

Dependencies
------------
`composer.lock` is committed: it pins the exact version of every dependency, so every server and the CI install the same code, and it is the list to audit (`composer audit --locked`). `config.platform.php` in `composer.json` makes Composer resolve for PHP 8.5, the version production runs, so the lock always installs there even when it is updated on a newer PHP.

To change a dependency, run `composer update <package>` (or `composer require`) and commit `composer.lock` with `composer.json`. On a server, `composer install` installs exactly what the lock says.
