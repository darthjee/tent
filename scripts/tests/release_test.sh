#!/usr/bin/env bash
#
# Entry point of the release script tests: sources every part in release/ and
# runs every scenario_* function, exiting non-zero if any of them fails.
#
#   docker compose run --rm scripts_tests
#
# set -e is left off on purpose: assertions record their failures explicitly.
set -uo pipefail

TESTS_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_DIR="$(cd "$TESTS_DIR/../.." && pwd)"

for part in "$TESTS_DIR"/release/*.sh; do
  # shellcheck source=/dev/null
  source "$part" || exit 1
done

WORK_DIR="$(mktemp -d)" || exit 1
trap 'rm -rf "$WORK_DIR"' EXIT

run_scenario() {
  local scenario="$1" status

  SCENARIO_DIR="$WORK_DIR/$scenario"
  FAILURES_FILE="$SCENARIO_DIR/failures"
  mkdir -p "$SCENARIO_DIR" || return 1

  (
    setup_fixture
    "$scenario"
  )
  status=$?

  if [[ $status -eq 0 && ! -s "$FAILURES_FILE" ]]; then
    echo "ok   $scenario"
    return 0
  fi

  echo "FAIL $scenario (exit status $status)"
  if [[ -s "$FAILURES_FILE" ]]; then
    cat "$FAILURES_FILE"
  fi
  return 1
}

main() {
  local scenario total=0 failed=0

  for scenario in $(declare -F | awk '$3 ~ /^scenario_/ { print $3 }'); do
    total=$((total + 1))
    run_scenario "$scenario" || failed=$((failed + 1))
  done

  echo "$total scenarios, $failed failed"
  [[ $total -gt 0 && $failed -eq 0 ]]
}

{ main; exit; }
