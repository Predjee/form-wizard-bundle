#!/usr/bin/env sh
# Compares the @api surface of the working tree with a release tag: the first argument, else the newest release
# (pre-releases such as v0.6.0-rc.1 left out). A release that renamed its namespace has no surface to compare with.
set -eu

tool_dir=$(cd "$(dirname "$0")" && pwd)

if [ ! -x "$tool_dir/vendor/bin/roave-backward-compatibility-check" ]; then
    composer --working-dir="$tool_dir" update --no-interaction --no-progress --prefer-dist
fi

from=${1:-$(git tag --list 'v*' --sort=-v:refname | grep -v -e '-' | head -n 1)}

if [ -z "$from" ]; then
    echo "No release tag found; fetch the tags (git fetch --tags) or pass one." >&2
    exit 1
fi

echo "Comparing the @api surface with $from"
# GitHub Actions turns the github-actions format into annotations on the changed lines.
if [ -n "${GITHUB_ACTIONS:-}" ]; then
    set -- --format=console --format=github-actions
else
    set -- --format=console
fi

exec "$tool_dir/vendor/bin/roave-backward-compatibility-check" --from="$from" "$@"
