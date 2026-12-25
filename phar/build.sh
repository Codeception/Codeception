#!/usr/bin/env bash
# Builds codecept.phar for a release tag: phar/build.sh 6.0.0
#
# The sources are taken from `git archive <tag>`, so export-ignore rules apply
# and the phar contains the tagged code even when this script runs on another branch.
# Result: phar/build/codecept.phar
set -euo pipefail

BOX_VERSION=4.7.1
BOX_CHECKSUM=aedabb38bad96a90868603f118956c3faa662b545c06be66df1b145aba703c0a

TAG=${1:-}
if [[ ! "$TAG" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-(alpha|beta|RC)[0-9]+)?$ ]]; then
    echo "Usage: $0 <release tag, e.g. 6.0.0>" >&2
    exit 1
fi

PHAR_DIR=$(cd "$(dirname "$0")" && pwd)
ROOT_DIR=$(dirname "$PHAR_DIR")
BUILD_DIR="$PHAR_DIR/build"

rm -rf "$BUILD_DIR"
mkdir -p "$BUILD_DIR/codeception"
git -c safe.directory="$ROOT_DIR" -C "$ROOT_DIR" archive "$TAG" | tar -x -C "$BUILD_DIR/codeception"
cp "$PHAR_DIR/composer.json" "$PHAR_DIR/box.json" "$PHAR_DIR/stub.php" "$BUILD_DIR/"

cd "$BUILD_DIR"
composer config repositories.codeception "{\"type\": \"path\", \"url\": \"codeception\", \"options\": {\"symlink\": false, \"versions\": {\"codeception/codeception\": \"$TAG\"}}}"
# the alias is for modules that only accept Codeception 5
composer require --no-update "codeception/codeception:$TAG as 5.4.0"
composer update --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress \
    --ignore-platform-req=ext-apcu \
    --ignore-platform-req=ext-mongodb \
    --ignore-platform-req=ext-phalcon

curl -fsSL -o box.phar "https://github.com/box-project/box/releases/download/$BOX_VERSION/box.phar"
echo "$BOX_CHECKSUM  box.phar" | sha256sum -c
php -d phar.readonly=0 box.phar compile --no-interaction

# --no-redirect: otherwise app.php runs the copy in ./vendor instead of the phar
# only the first line: the bundled module versions follow it
php codecept.phar --version --no-redirect | sed -n 1p | grep -F "$TAG"
