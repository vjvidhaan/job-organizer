#!/usr/bin/env bash
# run_tests.sh — run the pipeline unit/smoke tests.
set -e
cd "$(dirname "$0")/.."
if ! command -v php >/dev/null 2>&1; then echo "PHP not found"; exit 1; fi
php tests/pipeline_test.php
