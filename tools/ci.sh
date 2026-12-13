#!/bin/sh
# Run the CI checks in the PHP 8.6 image built from tools/Dockerfile, the
# same PHP as production and the CI.
#
#   tools/ci.sh                 composer install, then composer ci
#   tools/ci.sh cs-fix          composer install, then any composer script
#   tools/ci.sh -- update foo   any composer command, without the install
set -eu

root=$(cd "$(dirname "$0")/.." && pwd)
image=nerdz-php-ci

docker build -q -t "$image" "$root/tools" >/dev/null

run() {
    docker run --rm -u "$(id -u):$(id -g)" \
        -e COMPOSER_HOME=/tmp/composer -e COMPOSER_ROOT_VERSION=dev-master \
        -v "$root:/app" "$image" composer --no-interaction "$@"
}

if [ "${1:-}" = "--" ]; then
    shift
    run "$@"
else
    [ $# -gt 0 ] || set -- ci
    run install --no-progress
    run "$@"
fi
