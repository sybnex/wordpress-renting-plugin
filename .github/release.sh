#!/usr/bin/env bash
# Builds kiss-miete.zip and update.json. With GH_TOKEN it also publishes them as a release, unless that version exists.
set -euo pipefail
cd "$(dirname "$0")/.."
header() { sed -nE "s/^ \* $1: +(.+)$/\1/p" kiss-miete.php; }
version=$(header Version)
[[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]] || { echo "::error::Version must look like 1.2.3"; exit 1; }
grep -qF "'KM_VERSION', '$version'" kiss-miete.php || { echo "::error::Version and KM_VERSION differ"; exit 1; }
mkdir -p build
git archive --format=zip --prefix=kiss-miete/ -o build/kiss-miete.zip HEAD
php .github/changelog.php json "$version" "$(header 'Requires at least')" "$(header 'Requires PHP')" > build/update.json || { cat build/update.json; exit 1; }
cat build/update.json
[ -n "${GH_TOKEN:-}" ] || exit 0
if git ls-remote --exit-code --tags origin "refs/tags/v$version" > /dev/null; then
  echo "::notice::Version $version is already released."
  exit 0
fi
gh release create "v$version" build/kiss-miete.zip build/update.json --target "$(git rev-parse HEAD)" --title "$version" --notes "$(php .github/changelog.php notes "$version")"
