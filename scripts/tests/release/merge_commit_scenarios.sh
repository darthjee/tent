# Scenarios of read_merge_commit in main_ci.sh.
#
# Globals used: FIXTURE_DIR, ORIGIN_DIR, WAIT_OUTPUT, WAIT_ERRORS, HEAD_SHA
# Functions used: assertions.sh, fixture.sh, ci_stubs.sh, assert_wait
#   (wait_scenarios.sh)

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
