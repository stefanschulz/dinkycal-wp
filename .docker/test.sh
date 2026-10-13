#!/usr/bin/env bash
# Run the PHPUnit Integration suite inside the WordPress dev container.
#
# The repo is mounted read-only at /repo, so PHPUnit's result cache is redirected to /tmp.
set -euo pipefail
cd "$(dirname "$0")"

# Git Bash on Windows rewrites arguments that look like Unix paths (/repo -> a Windows path)
# before Docker sees them. Harmless everywhere else.
export MSYS_NO_PATHCONV=1

docker compose -f docker-compose.yml exec -T \
    -e WP_TESTS_DIR=/wp-tests-lib/tests-lib \
    wordpress \
    php /repo/vendor/bin/phpunit \
    --configuration /repo/phpunit-integration.xml.dist \
    --cache-directory /tmp/phpunit \
    "$@"
