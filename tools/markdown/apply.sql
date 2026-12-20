-- Writes the Markdown that run.php converted (md_migration) in place of the stored BBCode, in
-- one transaction, as the owner of the schema (postgres), with the site and the API stopped:
--   psql -U postgres -d nerdz -v ON_ERROR_STOP=1 -f tools/markdown/apply.sql
-- then the functions that read the messages (nerdz-api db/migrations/009_markdown.sql).
--
-- No trigger runs (session_replication_role = replica, for this transaction only): an
-- automatic conversion sends no notification, saves no revision, changes no time and is not
-- flood controlled. Nothing is written unless every value is converted, without errors, from
-- the text stored now: a message written or edited after run.php stops it.
\set ON_ERROR_STOP 1
BEGIN;
SET LOCAL session_replication_role = replica;

CREATE TEMPORARY TABLE md_targets (tbl text, key text, col text) ON COMMIT DROP;
INSERT INTO md_targets VALUES
    ('posts', 'hpid', 'message'),
    ('comments', 'hcid', 'message'),
    ('groups_posts', 'hpid', 'message'),
    ('groups_comments', 'hcid', 'message'),
    ('pms', 'pmid', 'message'),
    ('posts_revisions', 'counter', 'message'),
    ('comments_revisions', 'counter', 'message'),
    ('groups_posts_revisions', 'counter', 'message'),
    ('groups_comments_revisions', 'counter', 'message'),
    ('profiles', 'counter', 'biography'),
    ('groups', 'counter', 'description'),
    ('groups', 'counter', 'goal');

DO $$
DECLARE
t record;
problems bigint;
updated bigint;
total bigint := 0;
BEGIN
    IF EXISTS (SELECT 1 FROM md_migration WHERE status = 'error' OR markdown IS NULL OR source IS NULL) THEN
        RAISE EXCEPTION 'md_migration: values not converted (status error, or no markdown or source)';
    END IF;
    FOR t IN SELECT * FROM md_targets LOOP
        -- a value stored and not converted, or converted from another text
        EXECUTE format('
            SELECT count(*) FROM %1$I x
            LEFT JOIN md_migration m ON m.tbl = %2$L AND m.col = %3$L AND m.id = x.%4$I
            WHERE x.%3$I IS NOT NULL AND x.%3$I <> %5$L AND (m.id IS NULL OR m.source <> md5(x.%3$I))',
            t.tbl, t.tbl, t.col, t.key, '') INTO problems;
        IF problems > 0 THEN
            RAISE EXCEPTION '%.%: % values changed or added after the conversion: run run.php again', t.tbl, t.col, problems;
        END IF;
        EXECUTE format('
            UPDATE %1$I x SET %3$I = m.markdown FROM md_migration m
            WHERE m.tbl = %2$L AND m.col = %3$L AND m.id = x.%4$I AND m.source = md5(x.%3$I)
              AND m.markdown IS DISTINCT FROM x.%3$I',
            t.tbl, t.tbl, t.col, t.key);
        GET DIAGNOSTICS updated = ROW_COUNT;
        RAISE NOTICE '%.%: % values written', t.tbl, t.col, updated;
        total := total + updated;
    END LOOP;
    RAISE NOTICE 'total: % values written', total;
END $$;

COMMIT;
