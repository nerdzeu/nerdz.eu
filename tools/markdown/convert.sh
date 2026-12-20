#!/bin/sh
# Converts the stored messages to Markdown into md_migration (tools/markdown/run.php), with
# WORKERS processes in parallel, then prints the count of each status. The database is not
# changed otherwise: apply.sql writes the result.
#
#   tools/markdown/convert.sh 'pgsql:host=127.0.0.1;port=5432;dbname=nerdz' postgres PASSWORD [WORKERS]
#
# Extra options for run.php (--site-host, --static-host, --media-host: www.nerdz.eu,
# static.nerdz.eu, media.nerdz.eu by default) go in RUN_OPTIONS.
set -eu
dsn=$1 user=$2 password=$3 workers=${4:-8}
dir=$(cd "$(dirname "$0")" && pwd)
logs=$(mktemp -d)
pids=""
w=0
while [ "$w" -lt "$workers" ]; do
    # shellcheck disable=SC2086
    php "$dir/run.php" --dsn="$dsn" --user="$user" --password="$password" --workers="$workers" --worker="$w" ${RUN_OPTIONS:-} > "$logs/$w.log" 2>&1 &
    pids="$pids $!"
    w=$((w + 1))
done
failed=0
for pid in $pids; do
    wait "$pid" || failed=1
done
cat "$logs"/*.log
rm -rf "$logs"
[ "$failed" = 0 ] || { echo "a worker failed" >&2; exit 1; }
php -r '
$pdo = new PDO($argv[1], $argv[2], $argv[3]);
foreach ($pdo->query("SELECT status, count(*) FROM md_migration GROUP BY 1 ORDER BY 1") as $r) {
    printf("%-10s %d\n", $r[0], $r[1]);
}' "$dsn" "$user" "$password"
