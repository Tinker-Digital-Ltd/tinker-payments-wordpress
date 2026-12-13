#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SLUG="tinker-payments-wordpress"
MAIN_FILE="$ROOT_DIR/tinker-payments-wordpress.php"
BUILD_DIR="$ROOT_DIR/build"
TMP_DIR="$(mktemp -d "/tmp/${SLUG}.XXXXXX")"
STAGE_DIR="$TMP_DIR/$SLUG"

cleanup() {
  rm -rf "$TMP_DIR"
}
trap cleanup EXIT

VERSION="$(sed -n 's/^ \* Version:[[:space:]]*//p' "$MAIN_FILE" | head -n1 | tr -d '\r')"
if [[ -z "$VERSION" ]]; then
  echo "Could not detect plugin version from $MAIN_FILE"
  exit 1
fi

mkdir -p "$STAGE_DIR"

rsync -a \
  --exclude '.git' \
  --exclude '.github' \
  --exclude '.idea' \
  --exclude '.vscode' \
  --exclude 'build' \
  --exclude 'tests' \
  --exclude 'vendor' \
  --exclude '.DS_Store' \
  --exclude '.phpunit.result.cache' \
  --exclude 'phpunit.xml.dist' \
  --exclude 'phpcs.xml.dist' \
  --exclude 'phpstan.neon.dist' \
  "$ROOT_DIR/" "$STAGE_DIR/"

composer install \
  --working-dir "$STAGE_DIR" \
  --no-dev \
  --optimize-autoloader \
  --classmap-authoritative \
  --no-interaction \
  --prefer-dist

mkdir -p "$BUILD_DIR"
ZIP_PATH="$BUILD_DIR/${SLUG}-${VERSION}.zip"

(
  cd "$TMP_DIR"
  zip -rq "$ZIP_PATH" "$SLUG"
)

echo "Built: $ZIP_PATH"
