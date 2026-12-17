#!/usr/bin/env bash
# Regenerates the versioned fixtures and compares the library with Python on its whole standard library.
# Needs Docker and an installed vendor/. Usage: tools/compare_stdlib.sh
set -euo pipefail

PYTHON_IMAGE=python:3.15.3-slim
PHP_IMAGE=php:${PHP_VERSION:-8.3}-cli

cd "$(dirname "$0")/.."
export MSYS_NO_PATHCONV=1
root=$(pwd -W 2>/dev/null || pwd)
# On Linux, files written by the containers belong to whoever runs the script.
user=()
if [ "$(uname -s)" = Linux ]; then user=(--user "$(id -u):$(id -g)"); fi
run() { docker run --rm "${user[@]}" -e PYTHONDONTWRITEBYTECODE=1 -v "$root:/app" -w /app "$@"; }
php() { run "$PHP_IMAGE" php -d memory_limit=1G "$@"; }

mkdir -p build
rm -rf build/stdlib

echo "== Fixtures are what Python generates"
run "$PYTHON_IMAGE" python tools/oracle_fixtures.py
run "$PYTHON_IMAGE" python tools/oracle_tokens.py tests/fixtures/tokens.jsonl tests/fixtures
git diff --exit-code --stat -- tests/fixtures

echo "== Standard library"
run "$PYTHON_IMAGE" sh -c 'cp -r /usr/local/lib/python3.15 build/stdlib'
run "$PYTHON_IMAGE" python tools/oracle_tokens.py build/tokens.jsonl build/stdlib
php tools/compare_tokens.php build/tokens.jsonl
run "$PYTHON_IMAGE" python tools/oracle_modules.py build/modules.jsonl 0 build/stdlib
php tools/compare_trees.php module build/modules.jsonl
php tools/compare_trees.php tolerant build/modules.jsonl
