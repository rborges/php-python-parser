#!/usr/bin/env bash
# Prints the changelog section of a version, and fails when there is none. Usage: tools/release_notes.sh v0.1.0
set -euo pipefail

tag=${1:-}
if ! [[ "$tag" =~ ^v(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)\.(0|[1-9][0-9]*)$ ]]; then
    echo "'$tag' is not vMAJOR.MINOR.PATCH" >&2
    exit 1
fi
notes=$(awk -v header="## [${tag#v}] - " '
    index($0, header) == 1 { found = 1; next }
    /^## / || /^\[[^]]*\]: / { found = 0 }
    found { print }
' "$(dirname "$0")/../CHANGELOG.md")
if ! grep -q '[^[:space:]]' <<< "$notes"; then
    echo "CHANGELOG.md has no section for $tag" >&2
    exit 1
fi
printf '%s\n' "$notes"
