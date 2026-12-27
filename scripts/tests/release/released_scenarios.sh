# Scenarios of the start-up checks of release.sh: a version already released and
# one merged but not tagged.
#
# Globals used: FIXTURE_DIR, ORIGIN_DIR, STUB_DIR, VERSION, PASSED_RUN,
#   PASSED_STATUS, RELEASE_OUTPUT, RELEASE_ERRORS
# Functions used: assertions.sh, fixture.sh, ci_stubs.sh, release_stubs.sh,
#   pr_line, calls_to (resume_scenarios.sh)

# The release commit of VERSION squashed on main of origin, untagged, and listed
# by gh as merged. Sets MERGED_SHA.
merge_untagged() {
  push_main "Bump version to $VERSION (#7)"
  MERGED_SHA="$(fixture_git rev-parse HEAD)"
  respond merged_prs 0 "$(merged_line "$VERSION" "$MERGED_SHA")"
}

merged_line() {
  pr_line 7 "release/project-$1" abc123 false "$2"
}

assert_untagged_stop() {
  assert_status 1
  assert_contains "$RELEASE_ERRORS" "$VERSION was merged but not tagged" "reason"
  assert_no_tag
  assert_equals 0 "$(calls_to 'pr create')" "PRs created"
}

assert_no_command() {
  [[ "$RELEASE_ERRORS" != *"git "* ]] || fail "command printed: $RELEASE_ERRORS"
}

tag_command() {
  echo "git fetch origin && git tag $VERSION $MERGED_SHA && git push --no-follow-tags origin refs/tags/$VERSION"
}

push_command() {
  echo "git push --no-follow-tags origin refs/tags/$VERSION"
}

scenario_released_already() {
  local main

  setup_release
  origin_git tag "$VERSION" main || abort "could not tag"
  origin_git tag 100.0.0 main || abort "could not tag"
  main="$(origin_git rev-parse main)"
  respond head_prs 0 "$(merged_line "$VERSION" "$main")"

  run_confirmed "$VERSION"

  assert_status 0
  assert_contains "$RELEASE_OUTPUT" "$VERSION is already released" "output"
  assert_contains "$(cat "$STUB_DIR/gh.log")" \
    "--state merged --head release/project-$VERSION" "query"
  assert_equals "$main" "$(origin_git rev-parse main)" "main"
  assert_no_local_branch
  assert_equals 0 "$(calls_to 'pr create')" "PRs created"
}

scenario_released_tag_on_another_commit() {
  setup_release
  origin_git tag "$VERSION" main || abort "could not tag"
  respond head_prs 0 "$(merged_line "$VERSION" abc123)"

  run_confirmed "$VERSION"

  assert_status 1
  assert_contains "$RELEASE_ERRORS" \
    "The tag $VERSION is on $(origin_git rev-parse main)" "reason"
  assert_no_local_branch
}

scenario_released_failed_query() {
  setup_release
  origin_git tag "$VERSION" main || abort "could not tag"
  respond head_prs 1

  run_confirmed "$VERSION"

  assert_status 1
  assert_contains "$RELEASE_ERRORS" "Could not list the pull requests" "reason"
  assert_equals 3 "$(calls_of head_prs)" "attempts"
}

scenario_untagged_green() {
  local argument

  setup_release
  merge_untagged

  for argument in "$VERSION" 9.8.6 patch minor major; do
    run_confirmed "$argument"
    assert_untagged_stop
    assert_contains "$RELEASE_ERRORS" "$(tag_command)" "$argument"
  done
  assert_contains "$(cat "$STUB_DIR/gh.log")" "--state merged --limit 200" "query"
}

# The highest merged release is the one looked at, whatever the order.
scenario_untagged_highest_merged_release() {
  setup_release
  push_main "Releases"
  MERGED_SHA="$(fixture_git rev-parse HEAD)"
  origin_git tag 9.0.0 main || abort "could not tag"
  respond merged_prs 0 "$(merged_line 9.0.0 "$MERGED_SHA")" \
    "$(merged_line "$VERSION" "$MERGED_SHA")" \
    "$(pr_line 9 release/project-99.0.0 abc123 true def456)"

  run_confirmed patch

  assert_untagged_stop
}

scenario_untagged_red() {
  setup_release
  merge_untagged
  setup_stubs
  respond merged_prs 0 "$(merged_line "$VERSION" "$MERGED_SHA")"
  respond check_runs 0 'check:circleci-checks|failure|test-and-release'
  respond statuses 0

  run_confirmed "$VERSION"

  assert_untagged_stop
  assert_contains "$RELEASE_ERRORS" "CI: red" "state"
  assert_contains "$RELEASE_ERRORS" "higher than $VERSION" "ways out"
  assert_no_command
}

scenario_untagged_failed_ci_query() {
  setup_release
  merge_untagged
  setup_stubs
  respond merged_prs 0 "$(merged_line "$VERSION" "$MERGED_SHA")"
  respond check_runs 0 "$PASSED_RUN"
  respond statuses 1 "$PASSED_STATUS"

  run_confirmed "$VERSION"

  assert_untagged_stop
  assert_contains "$RELEASE_ERRORS" "could not be queried" "state"
  assert_equals 3 "$(calls_of statuses)" "attempts"
  assert_no_command
}

scenario_untagged_skipped_by_a_higher_version() {
  setup_release
  merge_untagged

  run_confirmed 9.9.0

  assert_released 9.9.0
  assert_contains "$RELEASE_ERRORS" "$VERSION was merged but not tagged; it is being skipped" "warning"
}

scenario_untagged_dry_run() {
  setup_release
  merge_untagged

  run_release "" "$VERSION" --dry-run
  assert_untagged_stop
  assert_contains "$RELEASE_ERRORS" "$(tag_command)" "command"

  run_release "" 9.9.0 --dry-run
  assert_status 0
  assert_contains "$RELEASE_ERRORS" "it is being skipped" "warning"
  assert_contains "$RELEASE_OUTPUT" "Dry run: 9.9.0 committed" "dry run"
}

scenario_untagged_local_tag_on_the_merge_commit() {
  setup_release
  merge_untagged
  fixture_git tag "$VERSION" "$MERGED_SHA" || abort "could not tag"

  run_confirmed "$VERSION"

  assert_untagged_stop
  assert_contains "$RELEASE_ERRORS" "$(push_command)" "push command"
  [[ "$RELEASE_ERRORS" != *"git tag"* ]] || fail "tag command printed"
}

scenario_untagged_local_tag_elsewhere() {
  setup_release
  merge_untagged
  fixture_git tag "$VERSION" "$MERGED_SHA^" || abort "could not tag"

  run_confirmed "$VERSION"

  assert_untagged_stop
  assert_contains "$RELEASE_ERRORS" "the local tag $VERSION is on" "reason"
  assert_no_command
}

scenario_untagged_after_a_rejected_tag_push() {
  setup_release
  printf '#!/bin/sh\ncase "$1" in refs/tags/*) exit 1 ;; esac\n' > "$ORIGIN_DIR/hooks/update"
  chmod +x "$ORIGIN_DIR/hooks/update"
  run_confirmed "$VERSION"
  assert_status 1
  rm -rf "$STUB_DIR/merged_prs"
  respond merged_prs 0 "$(merged_line "$VERSION" "$(origin_git rev-parse main)")"

  run_confirmed "$VERSION"

  assert_status 1
  assert_contains "$RELEASE_ERRORS" "Push it with:" "reason"
  assert_contains "$RELEASE_ERRORS" "$(push_command)" "push command"
  assert_equals 1 "$(calls_to 'pr create')" "PRs created"
}
