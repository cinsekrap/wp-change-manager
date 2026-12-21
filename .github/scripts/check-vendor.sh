#!/usr/bin/env bash
# Proves the committed vendor/ is exactly what composer.lock installs.
#
# vendor/ is committed because the server has no Composer, so a changed file in there would
# ship to every site. This installs from composer.lock into an empty vendor/ and compares
# every file. Run it before anything loads code from vendor/.
#
# The commit must be clean: vendor/ in the working tree is replaced, then restored.
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"

if [ -n "$(git status --porcelain vendor | head -1)" ]; then
  echo "vendor/ has uncommitted changes; commit or discard them first." >&2
  exit 1
fi

work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

# Keeps the project's own entry in installed.php the same on every branch.
export COMPOSER_ROOT_VERSION=dev-main

rm -rf vendor
composer install --no-scripts --no-plugins --no-interaction --no-progress --prefer-dist

# A scratch index gives git's own comparison (line endings, modes, symlinks) without
# touching the real one. -f includes files a .gitignore would hide.
export GIT_INDEX_FILE="$work/index"
git read-tree HEAD
git -c core.safecrlf=false add -A -f vendor
git diff --cached --no-renames --name-only HEAD -- vendor > "$work/changed"
unset GIT_INDEX_FILE

# Two things in Composer's generated files legitimately differ: the project's own commit
# hash, and the list of this app's own classes, which goes stale harmlessly between updates.
normalise() {
  sed -E \
    -e "/^ *'(App|Database|Tests)\\\\\\\\[A-Za-z0-9_\\\\]+' => (\\\$baseDir|__DIR__ \. '\/\.\.\/\.\.') \. '\/(app|database|tests)\/[A-Za-z0-9_\/]+\.php',\$/d" \
    -e "s/^( *'reference' => )('[0-9a-f]{40}'|null|NULL),\$/\1REF,/"
}

: > "$work/bad"
while IFS= read -r path; do
  case "$path" in
    vendor/composer/autoload_classmap.php|vendor/composer/autoload_static.php|vendor/composer/installed.php)
      git show "HEAD:$path" | normalise > "$work/committed"
      normalise < "$path" > "$work/clean"
      if ! diff -u "$work/committed" "$work/clean" > "$work/diff"; then
        echo "$path" >> "$work/bad"
        head -40 "$work/diff"
      fi
      ;;
    *) echo "$path" >> "$work/bad" ;;
  esac
done < "$work/changed"

rm -rf vendor
git checkout -q HEAD -- vendor

if [ -s "$work/bad" ]; then
  echo "::error::vendor/ is not what composer.lock installs ($(wc -l < "$work/bad" | tr -d ' ') files differ)"
  head -50 "$work/bad"
  exit 1
fi
echo "vendor/ matches a clean install from composer.lock"
