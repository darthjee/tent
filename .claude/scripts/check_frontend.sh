#!/usr/bin/env bash
set -euo pipefail
set -x

export COMPOSE_PROJECT_NAME="$(./scripts/compose_project_name.sh)"

docker compose run --rm frontend_dev npm test
docker compose run --rm frontend_dev npm run lint
