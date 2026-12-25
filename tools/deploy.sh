#!/usr/bin/env bash
# The production deploy of nerdz.eu, run on the server in the site's checkout
# (~/nerdz/php/websites/nerdz.eu, inside the nerdzeu/docker checkout ~/nerdz).
# The Deploy workflow runs it over SSH, with a key that can run nothing else
# (authorized_keys: command="…/tools/deploy.sh",restrict). It also runs by hand.
#
#   tools/deploy.sh            master, as GitHub has it
#
# 1. When composer.lock changed the production packages: composer install --no-dev, in the php
#    container, on a copy (tmp/vendor-next: a failure changes nothing of the site), and the new
#    packages go in class/vendor before the code that needs them. The removed ones leave it last.
# 2. master, fast-forward only, and the templates (tpl/0, tpl/1) at the commits it pins.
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

# The production packages of composer.lock (name and version) in a commit: dev packages
# (the CI tools) are not installed here.
packages() { git show "$1:composer.lock" | jq -c '[.packages[] | {name, version}]'; }

next=tmp/vendor-next # composer.json, composer.lock and class/vendor of the commit to deploy

# opcache looks at a changed file again after opcache.revalidate_freq (2 seconds)
settle() { sleep 3; }

# composer install --no-dev of $next/composer.json and .lock, in $next/class/vendor
install_next() {
    compose run -T --rm --no-deps --user "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer \
        -w "/srv/http/nerdz.eu/$next" php composer install --no-dev --no-interaction < /dev/null
}

# class/vendor/composer and autoload.php as in $next. After the packages, when it adds them, and
# before, when it removes them: the autoloader never names a file that is not there.
use_autoloader() {
    rsync -a "$next/class/vendor/composer" "$next/class/vendor/autoload.php" class/vendor/
    settle
}

# add_packages BEFORE COMMIT: the packages of COMMIT in class/vendor, with the ones of BEFORE that it
# removes, so that the code of both runs
add_packages() {
    step "composer install --no-dev (the production packages changed)"
    rm -rf "$next"
    mkdir -p "$next/class" class/vendor
    # from a copy of the current ones composer downloads only what changed, and it keeps the name
    # of the class of the autoloader: its old and new files work together while opcache has both
    cp -a class/vendor "$next/class/"
    jq -s '.[0].require as $old | .[1] | .require = $old + .require | del(."require-dev")' \
        <(git show "$1:composer.json") <(git show "$2:composer.json") > "$next/composer.json"
    jq -s '.[0].packages as $old | .[1] | [.packages[].name] as $names | ."packages-dev" = []
        | .packages += [$old[] | select(.name | IN($names[]) | not)]' \
        <(git show "$1:composer.lock") <(git show "$2:composer.lock") > "$next/composer.lock"
    if ! install_next; then
        # a removed package can need an old version of another one
        echo "WARNING: the old and the new packages can't be installed together: only the new ones, the site can fail for some seconds"
        only_packages_of "$2"
    fi
    rsync -a --exclude=/composer --exclude=/autoload.php "$next/class/vendor/" class/vendor/
    use_autoloader
}

# only_packages_of COMMIT: in $next, exactly its packages
only_packages_of() {
    git show "$1:composer.json" > "$next/composer.json"
    git show "$1:composer.lock" > "$next/composer.lock"
    install_next
}

if [[ ${1:-} != --after ]]; then
    step "pull"
    [[ -z $(git status --porcelain --untracked-files=no) ]] || { git status --short; echo "the checkout has local changes: deploy refused"; exit 1; }
    [[ $(git rev-parse --abbrev-ref HEAD) == master ]] || { echo "the checkout is not on master: deploy refused"; exit 1; }
    before=$(git rev-parse HEAD)
    git fetch -q origin master
    target=$(git rev-parse FETCH_HEAD)
    git merge-base --is-ancestor "$before" "$target" || { echo "the checkout has commits that master does not have: deploy refused"; exit 1; }
    # downloaded now, so that the templates change right after the code
    for tpl in tpl/0 tpl/1; do
        if [[ -e $tpl/.git ]]; then git -C "$tpl" fetch -q origin; fi
    done
    rm -rf "$next"
    if [[ $(packages "$before") != "$(packages "$target")" ]]; then
        add_packages "$before" "$target"
    fi
    git merge --ff-only -q "$target"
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

if [[ $(packages "$before") != "$(packages "$after")" ]]; then
    # not there when the version of this script that pulled did not add the packages first
    [[ -d $next ]] || add_packages "$before" "$after"
    step "only the packages of $(git log -1 --format=%h)"
    only_packages_of "$after"
    settle # the code of before is out of opcache
    use_autoloader
    rsync -a --delete --itemize-changes "$next/class/vendor/" class/vendor/ |
        sed -n 's/^\*deleting *//p' | cut -d/ -f1,2 | sort -u
    rm -rf "$next"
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
