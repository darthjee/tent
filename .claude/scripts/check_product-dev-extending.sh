#!/usr/bin/env bash
set -euo pipefail
set -x

export COMPOSE_PROJECT_NAME="$(./scripts/compose_project_name.sh)"

docker compose run --rm tent_tests composer tests
docker compose run --rm tent_tests composer lint
