#!/usr/bin/env sh
# Compares the @api surface of the working tree with a release tag: the first argument, else the newest v0.5.x.
set -eu

tool_dir=$(cd "$(dirname "$0")" && pwd)

if [ ! -x "$tool_dir/vendor/bin/roave-backward-compatibility-check" ]; then
    composer --working-dir="$tool_dir" update --no-interaction --no-progress --prefer-dist
fi

# versionsort.suffix makes v0.5.0-rc.4 sort before v0.5.0.
from=${1:-$(git -c versionsort.suffix=- tag --list 'v0.5.*' --sort=-v:refname | head -n 1)}

if [ -z "$from" ]; then
    echo "No v0.5.x tag found; fetch the tags (git fetch --tags) or pass one." >&2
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
