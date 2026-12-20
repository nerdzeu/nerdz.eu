# BBCode → Markdown

Messages (posts, comments, project posts and comments, PMs, their revisions, biographies,
project descriptions and goals) move from BBCode, stored HTML-escaped, to Markdown, stored
as the user wrote it.

## The format

CommonMark (league/commonmark) with GitHub's autolinks, strikethrough and tables, plus:

- kept as BBCode, because the database reads them or Markdown has no equivalent:
  `[user]`, `[project]`, `[commentquote=…]…[/commentquote]` and
  `[spoiler]`/`[spoiler=label]…[/spoiler]` (on lines of their own), `[m]`, `[math]`, `[wat]`
- HTML: only `<small>`, `<big>`, `<u>`, `<b>`, `<i>`, `<del>`, without attributes; any
  other HTML is text (`<big>` is served as a span: the element is obsolete)
- the API sends `X-Nerdz-Message-Format: markdown`: the app renders what the server stores
- links: http(s), mailto and the site's paths only; external ones through out.php
- embeds: a link alone on its line to YouTube, Vimeo, Dailymotion, Facebook videos, Imgur,
  Twitter/X, Gist, Spotify, SoundCloud, Deezer; the player is built from the id only
- the guide is /formatting.php (/bbcode.php redirects there), the button "Formatting"

## The conversion (tools/markdown/)

The stored message goes through the old renderer (Messages::bbcode); the Markdown is
written from its HTML, and checked: rendered by the new renderer it must give the same tree.
Markdown that people already wrote (`*vero*` in a sentence, `_molto_`, `**x**`, `` `code` ``)
is kept; roleplay (`*pat pat*`, `No *trollface*`) and anything else stays literal.

On the copy of production of 2026-12-19: 484,228 values; 482,814 render the same,
1,338 render with their authors' Markdown, 12 need every punctuation escaped, 64 differ
(formatting around a block, whitespace). No errors.

## Steps

1. [x] site: Markdown::render in place of bbcode(); messages stored raw (no
       htmlspecialchars); parseQuote writes [commentquote] on lines of its own; getcode.php
       reads fenced code; previews, search, feeds, notifications on raw text
2. [x] themes (nerdz-template-black, nerdz-template-minimal): editor autocomplete,
       formatting guide, seeds of the CI
3. [x] database: hashtag() reads ```lang fences, strip_tags() and mention() skip Markdown
       code and links (nerdz-api db/migrations/009_markdown.sql)
4. [x] API: messages stored raw, previews of Markdown, the format header
5. [x] app: renders and writes Markdown, by the header; to be released before the migration
6. [x] migration: one transaction, SET LOCAL session_replication_role = replica (no
       trigger: no notification, no revision, no time change), every table updated from
       the converted text; rehearsed on a local copy of production
7. [x] production (2026-12-20, 18:05–18:12 UTC): app 1.0.12, API 1.6.0, site #305; 484,297
       values converted, 0 errors, 309,443 written; backup ~/backups/nerdz-pre-markdown-20261220.dump
       (pg_dump -Fc) on the server

## Checked locally (2026-12-20)

- site 319 tests, phpstan, cs; both themes' CI site checks (render, PHP logs, html-validate)
- the site and the API run on the migrated copy: pages of every feature, comments with
  quotes, a post, edit, comment quote, PM, preview, getcode; tags, mentions and revisions
  made by the triggers; no PHP error
- the app parses all 484,228 converted values, each in time linear in its length
- rehearsal from the BBCode copy: conversion 34 s (8 workers), apply + 009 5 s, the same
  Markdown as the first run; counts of notifications, revisions, mentions, tags, times
  unchanged by the apply

## Production runbook

Before: merge the PRs (site, both themes, API, app); release the app (it follows the header,
so it works before and after the switch); build and push the API image nerdzeu/nerdz-api:X.Y.Z
from api master; bump it in nerdzeu/docker.

The switch, about 3 minutes offline (in ~/nerdz on the server):

1. `docker compose stop nginx api`: no reads of the new code on old data, no writes
2. backup: a snapshot of nerdz_db (bacup@plox), kept until the switch is confirmed
3. site: `git pull --ff-only` in php/websites/nerdz.eu, both templates, `composer install
   --no-dev` inside the php container
4. `docker compose exec -T php sh tools/markdown/convert.sh 'pgsql:host=postgres;dbname=nerdz'
   <user> <password> 8`: 0 errors
5. `apply.sql`, then the API's `009_markdown.sql`, piped into `docker compose exec -T postgres
   psql -v ON_ERROR_STOP=1 -U postgres -d nerdz`
6. `docker compose pull api && docker compose up -d api nginx`; php-fpm reload
   (`kill -USR2 1` in php); `VACUUM ANALYZE` the 12 updated tables
7. check: home, a post with code, a comment quote, /formatting.php, error.log, the API header
8. later: DROP TABLE md_migration

Rollback: restore the snapshot, `git checkout` the previous site commit, the previous API tag.
