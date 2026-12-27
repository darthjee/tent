# Scenarios of the CI waits: pr.sh, main_ci.sh and the loop in ci_wait.sh.
#
# Globals used: FIXTURE_DIR, ORIGIN_DIR, STUB_DIR, WAIT_STATUS, WAIT_OUTPUT,
#   WAIT_ERRORS
# Functions used: assertions.sh, fixture.sh, ci_stubs.sh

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

scenario_wait_merge_commit() {
  local sha

  create_origin
  sha="$(loose_commit "Squash merge")" || abort "could not create the commit"
  git -C "$FIXTURE_DIR" push -q origin "$sha:refs/heads/main" || abort "could not push"
  # The commit is only known to be in origin/main after a fetch.
  git -C "$FIXTURE_DIR" update-ref refs/remotes/origin/main HEAD || abort "could not rewind"
  setup_stubs
  respond merge_commit 1
  respond merge_commit 0
  respond merge_commit 0 "$sha"

  run_wait read_merge_commit 7

  assert_wait 0 "2x10" "third attempt"
  assert_equals "$sha" "$WAIT_OUTPUT" "merge commit"
}

scenario_wait_merge_commit_unreadable() {
  local status

  create_origin
  for status in 0 1; do
    setup_stubs
    respond merge_commit "$status"

    run_wait read_merge_commit 7

    assert_wait 1 "2x10" "empty merge commit, gh status $status"
    assert_equals 3 "$(calls_of merge_commit)" "attempts"
    assert_equals "" "$WAIT_OUTPUT" "output"
    assert_contains "$WAIT_ERRORS" "Could not read the merge commit" "reason"
  done
}

scenario_wait_merge_commit_not_in_main() {
  local sha

  create_origin
  sha="$(loose_commit "Not merged")" || abort "could not create the commit"
  setup_stubs
  respond merge_commit 0 "$sha"

  run_wait read_merge_commit 7

  assert_wait 1 "" "not an ancestor"
  assert_equals "" "$WAIT_OUTPUT" "output"
  assert_contains "$WAIT_ERRORS" "is not in origin/main" "reason"
}

scenario_wait_merge_commit_fetch_failing() {
  create_origin
  rm -rf "$ORIGIN_DIR"
  setup_stubs
  respond merge_commit 0 "$HEAD_SHA"

  run_wait read_merge_commit 7

  assert_wait 1 "2x10" "fetch failing"
  assert_contains "$WAIT_ERRORS" "Could not fetch origin" "reason"
}
