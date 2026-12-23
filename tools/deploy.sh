#!/usr/bin/env bash
# The production deploy of nerdz.eu, run on the server in the site's checkout
# (~/nerdz/php/websites/nerdz.eu, inside the nerdzeu/docker checkout ~/nerdz).
# The Deploy workflow runs it over SSH, with a key that can run nothing else
# (authorized_keys: command="…/tools/deploy.sh",restrict). It also runs by hand.
#
#   tools/deploy.sh            master, as GitHub has it
#
# 1. git pull --ff-only, and the templates (tpl/0, tpl/1) at the commits master pins.
# 2. composer install --no-dev, in the php container, when composer.lock changed
#    the production packages.
# 3. A graceful php-fpm reload when data/ changed (APCu caches files of data/,
#    such as trusted-hosts.json, for up to a day).
# 4. The home page must answer 200, and data/error.log must not grow.
# 5. data/version.json: the version (the newest of CHANGELOG.md) and the commit that run, for
#    the footer. Then the versions of CHANGELOG.md the deploy brings are announced
#    (tools/announce.php, in the project ANNOUNCE_PROJECT of config.json).
#
# It never recreates or restarts containers, and never changes config.json.
set -euo pipefail

site=$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)
stack=$(cd "$site/../../.." && pwd) # ~/nerdz: docker-compose.yml
cd "$site"

step() { printf '\n==> %s\n' "$*"; }
compose() { (cd "$stack" && docker compose "$@"); }

if [[ ${1:-} != --after ]]; then
    step "pull"
    [[ -z $(git status --porcelain --untracked-files=no) ]] || { git status --short; echo "the checkout has local changes: deploy refused"; exit 1; }
    [[ $(git rev-parse --abbrev-ref HEAD) == master ]] || { echo "the checkout is not on master: deploy refused"; exit 1; }
    before=$(git rev-parse HEAD)
    git pull --ff-only -q
    # the new version of this script does the rest
    exec "$site/tools/deploy.sh" --after "$before"
fi
before=${2:?}
after=$(git rev-parse HEAD)

git submodule update --init -q tpl/0 tpl/1
echo "$(git log -1 --format='%h %s' "$before") -> $(git log -1 --format='%h %s')"
git submodule status tpl/0 tpl/1
if [[ $before == "$after" ]]; then
    echo "already at master"
fi
changed=$(git diff --name-only "$before" "$after")
# what was announced already: the CHANGELOG.md of before (none before the first version)
git show "$before:CHANGELOG.md" > tmp/changelog.before.md 2>/dev/null || rm -f tmp/changelog.before.md

# The production packages of composer.lock (name and version): dev packages
# (the CI tools) are not installed here.
packages() { git show "$1:composer.lock" | jq -c '[.packages[] | {name, version}]'; }
if grep -qx composer.lock <<< "$changed" && [[ $(packages "$before") != "$(packages "$after")" ]]; then
    step "composer install --no-dev (the production packages changed)"
    compose run --rm --no-deps --user "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer \
        -w /srv/http/nerdz.eu php composer install --no-dev --no-interaction
fi

if grep -q '^data/' <<< "$changed"; then
    step "php-fpm graceful reload (data/ changed)"
    compose exec -T php sh -c 'kill -USR2 1'
    sleep 2
fi

step "smoke test"
log=data/error.log
lines=$(wc -l < "$log" 2>/dev/null || echo 0)
code=$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 https://www.nerdz.eu/)
[[ $code == 200 ]] || { echo "https://www.nerdz.eu/ answered $code"; exit 1; }
sleep 1
new=$(( $(wc -l < "$log" 2>/dev/null || echo 0) - lines ))
if (( new > 0 )); then
    echo "data/error.log grew by $new lines:"
    tail -n "$new" "$log"
    exit 1
fi
echo "ok: https://www.nerdz.eu/ answers 200, data/error.log unchanged"

step "version"
version=$(sed -n 's/^## \([0-9]*\.[0-9]*\.[0-9]*\) - .*/\1/p' CHANGELOG.md 2>/dev/null | head -n 1)
printf '{"version": "%s", "commit": "%s", "deployed": "%s"}\n' "$version" "$after" "$(date -u +%FT%TZ)" > data/version.json.tmp
mv data/version.json.tmp data/version.json
echo "v${version:-none} at $(git log -1 --format=%h)"

step "announcements"
# a failure leaves the deploy done: the announcement can be posted again by hand
# (docker compose exec -T -w /srv/http/nerdz.eu php php tools/announce.php <the old CHANGELOG.md>)
if ! compose exec -T -w /srv/http/nerdz.eu php php tools/announce.php tmp/changelog.before.md; then
    echo "WARNING: the announcements failed (see above); the deploy is done"
fi
