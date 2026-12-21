#!/usr/bin/env bash
# Updates Composer and npm packages, then rebuilds vendor/ and public/build.
#
# Only takes versions at least 7 days old, except fixes for packages with a published
# security advisory. Needs Composer 2.11+ (older ones ignore the cooldown) and npm 11.17+.
# check-release-age.mjs checks the result independently on the pull request.
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"

export COMPOSER_ROOT_VERSION=dev-main
export COMPOSER_POLICY_COOLDOWN_PERIOD="7 days"
flags=(--no-install --no-scripts --no-plugins --no-interaction --no-progress)

composer --version | grep -qE 'version 2\.(1[1-9]|[2-9][0-9])\.' || { echo "Composer 2.11 or newer is needed" >&2; exit 1; }

echo "== Composer security fixes"
vulnerable=$(composer audit --locked --format=json --abandoned=ignore --no-plugins 2>/dev/null \
  | jq -r '.advisories | if type == "object" then keys[] else empty end' || true)
for package in $vulnerable; do
  composer update "$package" "${flags[@]}" --no-cooldown --with-all-dependencies --minimal-changes \
    || echo "::warning::No usable fix yet for $package"
done

echo "== Composer updates"
# A package locked less than 7 days ago would be downgraded or block everything, so it is
# left alone until it is old enough. 8 days covers the gap between tagging and publishing.
eligible=$(jq -r --arg skip "$vulnerable" '
  ($skip | split("\n")) as $skip
  | (.packages + ."packages-dev")[]
  | select((.time | sub("\\+00:00$"; "Z") | fromdateiso8601) < (now - 8 * 86400))
  | .name | select(IN($skip[]) | not)' composer.lock)
# shellcheck disable=SC2086
composer update $eligible "${flags[@]}"

echo "== npm security fixes"
npm audit fix --package-lock-only --ignore-scripts --min-release-age=0 || echo "::warning::npm audit fix left something unfixed"

echo "== npm updates"
# Same reason as above: hold packages that are still too new at their current version.
cp package-lock.json "${TMPDIR:-/tmp}/lock.before"
npm update --package-lock-only --ignore-scripts --min-release-age=7
node -e '
  const { readFileSync } = require("fs");
  const read = (f) => JSON.parse(readFileSync(f, "utf8")).packages;
  const before = read(process.argv[1]), after = read("package-lock.json");
  const older = (a, b) => a.localeCompare(b, "en", { numeric: true }) < 0;
  const down = Object.keys(after).filter((k) => before[k]?.version && older(after[k].version, before[k].version));
  if (down.length) { console.log("Would downgrade: " + down.join(", ")); process.exit(1); }
' "${TMPDIR:-/tmp}/lock.before" || {
  echo "::warning::Skipping npm updates this time: some locked versions are still under 7 days old"
  cp "${TMPDIR:-/tmp}/lock.before" package-lock.json
}

# Newer tools also rewrite unrelated metadata in the lock files. Without a version change
# there is nothing to ship, so put the originals back.
versions() { jq -Sc 'if .packages | type == "array" then [(.packages + ."packages-dev")[] | [.name, .version]] else .packages | map_values(.version) end'; }
for lock in composer.lock package-lock.json; do
  if [ "$(git show "HEAD:$lock" | versions)" = "$(versions < "$lock")" ]; then
    git checkout -q HEAD -- "$lock"
  fi
done
if git diff --quiet HEAD -- composer.lock package-lock.json; then
  echo "No updates"
  exit 0
fi

echo "== Rebuild"
rm -rf vendor
composer install --no-scripts --no-plugins --no-interaction --no-progress --prefer-dist
npm ci --ignore-scripts
# Tailwind reads the previous build too, so start from nothing.
rm -rf public/build
npm run build
