# Scenarios of the outcomes of the CI waits of pr.sh and main_ci.sh, and the
# helpers shared with loop_scenarios.sh and merge_commit_scenarios.sh.
#
# Globals used: STUB_DIR, WAIT_STATUS, WAIT_ERRORS
# Functions used: assertions.sh, ci_stubs.sh

HEAD_SHA=abc123
OPEN_PR="OPEN|false|$HEAD_SHA|MERGEABLE"
PASSED_RUN='check:circleci-checks|success|test-and-release'
PENDING_RUN='check:circleci-checks|pending|test-and-release'
PASSED_STATUS='status|success|ci/circleci: unit_test'

wait_pr() {
  run_wait wait_for_pr_checks 7 "$HEAD_SHA"
}

wait_main() {
  run_wait wait_for_main_checks "$HEAD_SHA"
}

green_checks() {
  respond check_runs 0 "$PASSED_RUN"
  respond statuses 0 "$PASSED_STATUS"
}

assert_wait() {
  assert_equals "$1" "$WAIT_STATUS" "$3 exit status"
  assert_equals "$2" "$(sleeps)" "$3 sleeps"
}

scenario_wait_pr_green() {
  setup_stubs
  respond pr_state 0 "$OPEN_PR"
  green_checks

  wait_pr

  assert_wait 0 "" "green"
  assert_line "$STUB_DIR/gh.log" \
    "api --paginate repos/{owner}/{repo}/commits/$HEAD_SHA/check-runs?per_page=100 -q .check_runs[] | [\"check:\" + .app.slug, (if .status == \"completed\" then .conclusion else \"pending\" end), .name] | @tsv"
  assert_line "$STUB_DIR/gh.log" \
    "api --paginate repos/{owner}/{repo}/commits/$HEAD_SHA/status?per_page=100 -q .statuses[] | [\"status\", .state, .context] | @tsv"
}

scenario_wait_pr_red_with_the_workflow_pending() {
  setup_stubs
  respond pr_state 0 "$OPEN_PR"
  respond check_runs 0 "$PENDING_RUN"
  respond statuses 0 'status|failure|ci/circleci: unit_test'

  wait_pr

  assert_wait 3 "" "red"
  assert_contains "$WAIT_ERRORS" "ci/circleci: unit_test" "failed name"
  assert_contains "$WAIT_ERRORS" "CI failed on $HEAD_SHA" "reason"
}

scenario_wait_pr_stops_before_the_checks() {
  local case_line status line message

  for case_line in \
    "4;OPEN|false|$HEAD_SHA|CONFLICTING;conflicts" \
    "5;OPEN|false|def456|CONFLICTING;run again" \
    "5;CLOSED|false|def456|CONFLICTING;is closed" \
    "5;OPEN|true|$HEAD_SHA|MERGEABLE;is a draft" \
    "5;MERGED|false|$HEAD_SHA|UNKNOWN;merged outside the script"; do
    IFS=';' read -r status line message <<< "$case_line"
    setup_stubs
    respond pr_state 0 "$line"
    green_checks

    wait_pr

    assert_wait "$status" "" "$message"
    assert_contains "$WAIT_ERRORS" "$message" "reason"
    assert_equals 0 "$(calls_of check_runs)" "$message: check queries"
  done
}

scenario_wait_pr_unknown_then_mergeable() {
  setup_stubs
  respond pr_state 0 "OPEN|false|$HEAD_SHA|UNKNOWN"
  respond pr_state 0 "$OPEN_PR"
  green_checks

  wait_pr

  assert_wait 0 "1x30" "unknown then mergeable"
  assert_equals "CI: green" "$WAIT_ERRORS" "progress printed once"
}

scenario_wait_pr_never_mergeable_times_out() {
  setup_stubs
  respond pr_state 0 "OPEN|false|$HEAD_SHA|UNKNOWN"
  green_checks

  wait_pr

  assert_wait 5 "90x30" "unknown"
}

scenario_wait_main_green_and_red() {
  setup_stubs
  green_checks

  wait_main

  assert_wait 0 "" "green"
  assert_equals 0 "$(calls_of pr_state)" "PR queries"

  setup_stubs
  respond check_runs 0 'check:circleci-checks|failure|test-and-release'
  respond statuses 0 "$PASSED_STATUS"

  wait_main

  assert_wait 3 "" "red"
}
