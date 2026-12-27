# Scenarios of scripts/release/checks.sh.
#
# Globals used: FIXTURE_DIR
# Functions used: assertions.sh, fixture.sh

# Classifies the given lines, each one "kind|state|name", comparing the whole
# output with the expected lines.
assert_verdict() {
  local expected="$1" message="$2" input="" line actual
  shift 2

  for line in "$@"; do
    input="${input}${line//|/$'\t'}"$'\n'
  done

  actual="$(printf '%s' "$input" | classify_checks)"
  assert_equals "$expected" "$actual" "$message"
}

load_checks() {
  # shellcheck source=/dev/null
  source "$FIXTURE_DIR/scripts/release/checks.sh" || abort "could not source checks.sh"
}

REQUIRED_PASSED='check:circleci-checks|success|test-and-release'

scenario_checks_check_run_states() {
  local state

  load_checks
  for state in success neutral skipped; do
    assert_verdict green "check run $state" "$REQUIRED_PASSED" "check:other|$state|some check"
  done
  assert_verdict $'pending\nsome check' "check run pending" \
    "$REQUIRED_PASSED" "check:other|pending|some check"
  for state in failure cancelled timed_out action_required stale startup_failure unheard_of; do
    assert_verdict $'red\nsome check' "check run $state" \
      "$REQUIRED_PASSED" "check:other|$state|some check"
  done
}

scenario_checks_commit_status_states() {
  local state

  load_checks
  assert_verdict green "status success" "$REQUIRED_PASSED" "status|success|ci/circleci: unit_test"
  assert_verdict $'pending\nci/circleci: unit_test' "status pending" \
    "$REQUIRED_PASSED" "status|pending|ci/circleci: unit_test"
  for state in failure error neutral skipped unheard_of; do
    assert_verdict $'red\nci/circleci: unit_test' "status $state" \
      "$REQUIRED_PASSED" "status|$state|ci/circleci: unit_test"
  done
}

scenario_checks_required_check() {
  local state

  load_checks
  assert_verdict green "success" "$REQUIRED_PASSED"
  for state in neutral skipped failure; do
    assert_verdict $'red\ntest-and-release' "$state" "check:circleci-checks|$state|test-and-release"
  done
  assert_verdict $'pending\ntest-and-release' "pending" \
    "check:circleci-checks|pending|test-and-release"
  assert_verdict missing "absent" "status|success|ci/circleci: unit_test"
  assert_verdict missing "other app" "check:other|success|test-and-release"
  assert_verdict missing "as a commit status" "status|success|test-and-release"
  assert_verdict green "neutral from another app" \
    "$REQUIRED_PASSED" "check:other|neutral|test-and-release"
}

scenario_checks_ignored_and_counted_names() {
  load_checks
  assert_verdict green "Codacy items are ignored" "$REQUIRED_PASSED" \
    "check:codacy-production|failure|Codacy Static Code Analysis" \
    "check:codacy-production|pending|Codacy Coverage" \
    "status|error|Codacy/PR Quality Review"
  assert_verdict $'red\ncodacy' "the prefix is case sensitive" \
    "$REQUIRED_PASSED" "status|failure|codacy"
  assert_verdict missing "only Codacy items" "status|success|Codacy"
  assert_verdict $'red\nGitGuardian Security Checks' "GitGuardian failed" \
    "$REQUIRED_PASSED" "check:gitguardian|failure|GitGuardian Security Checks"
  assert_verdict $'pending\nGitGuardian Security Checks' "GitGuardian pending" \
    "$REQUIRED_PASSED" "check:gitguardian|pending|GitGuardian Security Checks"
}

scenario_checks_precedence() {
  load_checks
  assert_verdict $'red\nfirst\nsecond' "red wins over missing and pending" \
    "status|pending|running" "status|failure|first" "status|error|second"
  assert_verdict missing "missing wins over pending" "status|pending|running"
  assert_verdict $'pending\nfirst\nsecond' "every pending name" \
    "$REQUIRED_PASSED" "status|pending|first" "status|pending|second"
}

scenario_checks_empty_and_malformed_input() {
  load_checks
  assert_verdict missing "empty input"
  assert_verdict $'red\nsomething' "unknown kind" "$REQUIRED_PASSED" "other|success|something"
  assert_verdict $'red\nsomething' "check run without an app" \
    "$REQUIRED_PASSED" "check:|success|something"
  assert_verdict $'red\nmalformed line: status success ' "no name" \
    "$REQUIRED_PASSED" "status|success"
  assert_verdict $'red\nmalformed line:   ' "empty line" "$REQUIRED_PASSED" ""
  assert_equals $'red\nmalformed line: status  ' \
    "$(printf 'status' | classify_checks)" "last line without a newline"
}

scenario_checks_names_are_not_evaluated() {
  local name="\$(touch $SCENARIO_DIR/evaluated) \\n *"

  load_checks
  assert_equals $'red\n'"$name" \
    "$(printf 'status\tfailure\t%s\n' "$name" | classify_checks)" "name kept as it is"
  [[ ! -e "$SCENARIO_DIR/evaluated" ]] || fail "the name was evaluated"
}
