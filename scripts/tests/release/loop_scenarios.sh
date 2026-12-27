# Scenarios of the poll loop in ci_wait.sh: missing check, timeouts and failed
# queries.
#
# Globals used: STUB_DIR, WAIT_ERRORS, OPEN_PR, PASSED_RUN, PENDING_RUN,
#   PASSED_STATUS
# Functions used: assertions.sh, ci_stubs.sh, the helpers of wait_scenarios.sh

scenario_wait_required_check_never_registered() {
  setup_stubs
  respond check_runs 0
  respond statuses 0 "$PASSED_STATUS"

  wait_main

  assert_wait 5 "20x30" "never registered"
  assert_contains "$WAIT_ERRORS" "never appeared" "reason"
}

scenario_wait_required_check_registered_late() {
  setup_stubs
  repeat 3 check_runs 0
  respond check_runs 0 "$PASSED_RUN"
  respond statuses 0

  wait_main

  assert_wait 0 "3x30" "registered late"
}

scenario_wait_timeout_prints_only_changes() {
  setup_stubs
  respond pr_state 0 "$OPEN_PR"
  respond check_runs 0 "$PENDING_RUN"
  respond statuses 0 "$PASSED_STATUS"

  wait_pr

  assert_wait 5 "90x30" "timeout"
  assert_equals $'CI: pending\n  - test-and-release\nTimed out waiting for CI on abc123' \
    "$WAIT_ERRORS" "progress"
}

# Each of the three queries of a poll, failing with an output that would pass.
scenario_wait_ten_consecutive_failures() {
  local query

  for query in pr_state check_runs statuses; do
    setup_stubs
    if [[ "$query" == pr_state ]]; then
      respond pr_state 1 "$OPEN_PR"
      green_checks
    else
      respond pr_state 0 "$OPEN_PR"
      respond "$query" 1 "$PASSED_RUN"
      [[ "$query" == check_runs ]] || respond check_runs 0 "$PASSED_RUN"
      [[ "$query" == statuses ]] || respond statuses 0 "$PASSED_STATUS"
    fi

    wait_pr

    assert_wait 1 "9x30" "$query failing"
    assert_equals 10 "$(calls_of "$query")" "$query calls"
    assert_contains "$WAIT_ERRORS" "failed 10 times in a row" "reason"
  done
}

scenario_wait_a_success_resets_the_failures() {
  setup_stubs
  repeat 9 check_runs 1
  respond check_runs 0 "$PENDING_RUN"
  repeat 9 check_runs 1
  respond check_runs 0 "$PASSED_RUN"
  respond statuses 0

  wait_main

  assert_wait 0 "19x30" "failures then success"
}

scenario_wait_failed_polls_count_for_the_missing_check() {
  setup_stubs
  repeat 9 check_runs 1
  repeat 9 check_runs 0
  repeat 9 check_runs 1
  respond check_runs 0
  respond statuses 0

  wait_main

  assert_wait 5 "27x30" "missing after failures"
}

scenario_wait_failed_polls_count_for_the_timeout() {
  local count=0

  setup_stubs
  while [[ $count -lt 10 ]]; do
    repeat 9 check_runs 1
    respond check_runs 0 "$PENDING_RUN"
    count=$((count + 1))
  done
  respond statuses 0

  wait_main

  assert_wait 5 "90x30" "timeout with failures"
}
