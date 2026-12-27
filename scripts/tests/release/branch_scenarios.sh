# Scenarios of the leftover release branch and of the cleanup of the release
# branches in branch.sh.
#
# Globals used: FIXTURE_DIR, SCENARIO_DIR, VERSION, BRANCH, RELEASE_ERRORS
# Globals set: CLEANUP_STATUS, CLEANUP_ERRORS
# Functions used: assertions.sh, fixture.sh, release_stubs.sh

# BRANCH is set by release_stubs.sh, which is sourced after this file.
delete_local_command() {
  echo "git branch -D $BRANCH"
}

delete_origin_command() {
  echo "git push origin --delete $BRANCH"
}

assert_leftover_stop() {
  assert_status 1
  assert_contains "$RELEASE_ERRORS" "already exists $1" "reason"
  assert_no_tag
}

assert_not_printed() {
  [[ "$RELEASE_ERRORS" != *"$1"* ]] || fail "printed: $1"
}

scenario_leftover_local_branch() {
  setup_release
  fixture_git branch -q "$BRANCH" || abort "could not branch"

  run_confirmed "$VERSION"

  assert_leftover_stop locally
  assert_contains "$RELEASE_ERRORS" "$(delete_local_command)" "local command"
  assert_not_printed "$(delete_origin_command)"
  assert_local_branch
}

scenario_leftover_origin_branch() {
  setup_release
  fixture_git push -q origin "main:refs/heads/$BRANCH" || abort "could not push"

  run_confirmed "$VERSION"

  assert_leftover_stop "on origin"
  assert_contains "$RELEASE_ERRORS" "$(delete_origin_command)" "origin command"
  assert_not_printed "$(delete_local_command)"
  assert_origin_branch
}

scenario_leftover_local_and_origin_branch() {
  setup_release
  fixture_git branch -q "$BRANCH" || abort "could not branch"
  fixture_git push -q origin "$BRANCH" || abort "could not push"

  run_confirmed "$VERSION"

  assert_leftover_stop locally
  assert_leftover_stop "on origin"
  assert_contains "$RELEASE_ERRORS" "$(delete_local_command)" "local command"
  assert_contains "$RELEASE_ERRORS" "$(delete_origin_command)" "origin command"
}

# A release branch, local and on origin, whose head is the current commit.
create_release_branch() {
  create_origin
  fixture_git branch -q "$BRANCH" || abort "could not branch"
  fixture_git push -q origin "$BRANCH" || abort "could not push"
}

# Runs delete_release_branches as a run started on the given branch would.
run_cleanup() {
  local start="$1" head="$2"

  # shellcheck disable=SC2016
  (
    cd "$FIXTURE_DIR" || exit 99
    "$BASH" -c '
      set -euo pipefail
      source "$0/summary.sh"
      source "$0/branch.sh"
      START_BRANCH="$1"
      START_COMMIT="$(git rev-parse HEAD)"
      trap restore_on_exit EXIT
      delete_release_branches "$2" "$3"
    ' "$FIXTURE_DIR/scripts/release" "$start" "$BRANCH" "$head"
  ) > "$SCENARIO_DIR/output" 2> "$SCENARIO_DIR/errors"
  CLEANUP_STATUS=$?
  CLEANUP_ERRORS="$(cat "$SCENARIO_DIR/errors")"
}

assert_cleaned_up() {
  assert_equals 0 "$CLEANUP_STATUS" "cleanup status ($CLEANUP_ERRORS)"
  assert_no_origin_branch
}

scenario_cleanup_started_on_the_release_branch() {
  local head

  create_release_branch
  head="$(fixture_git rev-parse HEAD)"
  push_main "Merged"
  fixture_git checkout -q "$BRANCH" || abort "could not switch"

  run_cleanup "$BRANCH" "$head"

  assert_cleaned_up
  assert_equals "" "$CLEANUP_ERRORS" "warnings"
  assert_no_local_branch
  assert_equals "$(origin_git rev-parse main)" "$(fixture_git rev-parse HEAD)" "commit"
  ! fixture_git symbolic-ref --quiet HEAD > /dev/null || fail "not detached"
}

scenario_cleanup_keeps_a_branch_ahead_of_the_head() {
  local head ahead

  create_release_branch
  head="$(fixture_git rev-parse HEAD)"
  ahead="$(loose_commit "Not pushed")" || abort "could not commit"
  fixture_git update-ref "refs/heads/$BRANCH" "$ahead" || abort "could not move the branch"

  run_cleanup main "$head"

  assert_cleaned_up
  assert_contains "$CLEANUP_ERRORS" "it was kept" "warning"
  assert_equals "$ahead" "$(fixture_git rev-parse "refs/heads/$BRANCH")" "branch kept"
  assert_on_branch main
}

scenario_cleanup_without_a_local_branch() {
  local head

  create_release_branch
  head="$(fixture_git rev-parse HEAD)"
  fixture_git branch -q -D "$BRANCH" || abort "could not delete"

  run_cleanup main "$head"

  assert_cleaned_up
  assert_equals "" "$CLEANUP_ERRORS" "warnings"
  assert_on_branch main
}
