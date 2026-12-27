# Scenarios of the stops of release.sh: confirmations, CI, the PR and the merge.
#
# Globals used: FIXTURE_DIR, STUB_DIR, VERSION, BRANCH, PASSED_RUN,
#   RELEASE_OUTPUT, RELEASE_ERRORS
# Functions used: assertions.sh, fixture.sh, ci_stubs.sh, release_stubs.sh

PR_LINE="PR: https://github.com/darthjee/tent/pull/7"
FAILED_RUN='check:circleci-checks|failure|test-and-release'

# Stopped with the PR open: the branches are kept and nothing is tagged.
assert_stopped_before_merge() {
  assert_status "$1"
  assert_on_branch main
  assert_local_branch
  assert_origin_branch
  assert_no_tag
  assert_contains "$RELEASE_ERRORS" "$PR_LINE" "PR URL"
}

# Stopped after the merge: merged, untagged and the branches are kept.
assert_stopped_before_tag() {
  assert_stopped_before_merge "$1"
  assert_equals "Bump version to $VERSION (#7)" \
    "$(origin_git log -1 --format=%s main)" "merged"
}

scenario_release_declined_before_merge() {
  local answer

  for answer in $'n\n' "" $'yess\n' $'\n'; do
    setup_release_again
    run_release "$answer" "$VERSION"

    assert_stopped_before_merge 6
    assert_equals 0 "$(grep -c '^pr merge' "$STUB_DIR/gh.log")" "'$answer': merges"
  done
}

# A first release or, after a stop, one with its branches removed.
setup_release_again() {
  if [[ ! -d "$SCENARIO_DIR/origin.git" ]]; then
    setup_release
    return
  fi
  fixture_git branch -q -D "$BRANCH" || abort "could not delete the branch"
  fixture_git push -q origin --delete "$BRANCH" || abort "could not delete on origin"
  setup_stubs
  respond check_runs 0 "$PASSED_RUN"
  respond statuses 0
}

scenario_release_declined_before_tag() {
  setup_release

  run_release $'YES\nno\n' "$VERSION"

  assert_stopped_before_tag 6
}

scenario_release_no_input_before_tag() {
  setup_release

  run_release $'Y\n' "$VERSION"

  assert_stopped_before_tag 6
}

scenario_release_ci_red_on_the_pr() {
  setup_release
  setup_stubs
  respond check_runs 0 "$FAILED_RUN"
  respond statuses 0

  run_confirmed "$VERSION"

  assert_stopped_before_merge 3
}

scenario_release_pr_closed() {
  setup_release
  respond pr_state 0 "CLOSED|false|abc123|MERGEABLE"

  run_confirmed "$VERSION"

  assert_stopped_before_merge 5
}

scenario_release_ci_red_on_main() {
  setup_release
  respond check_runs 0 "$FAILED_RUN"

  run_confirmed "$VERSION"

  assert_stopped_before_tag 3
}

scenario_release_pr_creation_fails() {
  setup_release
  : > "$STUB_DIR/create_fails"

  run_confirmed "$VERSION"

  assert_status 1
  assert_contains "$RELEASE_ERRORS" "Could not create the PR" "reason"
  assert_equals 1 "$(grep -c '^pr create' "$STUB_DIR/gh.log")" "attempts"
  assert_on_branch main
  assert_origin_branch
}

scenario_release_merge_fails() {
  setup_release
  echo fail > "$STUB_DIR/merge_mode"
  respond merged_state 0 OPEN

  run_confirmed "$VERSION"

  assert_stopped_before_merge 5
  assert_equals 1 "$(grep -c '^pr merge' "$STUB_DIR/gh.log")" "attempts"
}

scenario_release_merge_fails_with_an_unreadable_state() {
  setup_release
  echo fail > "$STUB_DIR/merge_mode"
  respond merged_state 1

  run_confirmed "$VERSION"

  assert_stopped_before_merge 1
}

scenario_release_merge_fails_but_merged() {
  setup_release
  echo fail_after > "$STUB_DIR/merge_mode"

  run_confirmed "$VERSION"

  assert_released
}
