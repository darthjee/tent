# Scenarios of release.sh: the tag, nothing to bump, a dirty tree on exit and
# Ctrl-C.
#
# Globals used: FIXTURE_DIR, ORIGIN_DIR, STUB_DIR, VERSION, BRANCH,
#   RELEASE_OUTPUT, RELEASE_ERRORS
# Functions used: assertions.sh, fixture.sh, release_stubs.sh,
#   assert_stopped_before_tag (release_stop_scenarios.sh)

scenario_release_tag_on_another_commit_of_origin() {
  setup_release
  echo "$VERSION parent" > "$STUB_DIR/tag_during_main_wait"

  run_confirmed "$VERSION"

  assert_status 1
  assert_contains "$RELEASE_ERRORS" "The tag $VERSION on origin is on" "reason"
  assert_equals "$(origin_git rev-parse 'main^')" \
    "$(origin_git rev-parse "refs/tags/$VERSION")" "tag not moved"
  assert_local_branch
  assert_origin_branch
}

scenario_release_local_tag_on_another_commit() {
  setup_release
  fixture_git tag "$VERSION" || abort "could not tag"

  run_confirmed "$VERSION"

  assert_stopped_before_tag 1
  assert_contains "$RELEASE_ERRORS" "The local tag $VERSION" "reason"
}

scenario_release_tag_already_on_the_merge_commit() {
  setup_release
  echo "$VERSION merge annotated" > "$STUB_DIR/tag_during_main_wait"

  run_confirmed "$VERSION"

  assert_released
  assert_contains "$RELEASE_OUTPUT" "is already on" "output"
  assert_equals tag "$(origin_git cat-file -t "refs/tags/$VERSION")" "tag kept"
}

scenario_release_rejected_tag_push() {
  setup_release
  printf '#!/bin/sh\ncase "$1" in refs/tags/*) exit 1 ;; esac\n' > "$ORIGIN_DIR/hooks/update"
  chmod +x "$ORIGIN_DIR/hooks/update"

  run_confirmed "$VERSION"

  assert_stopped_before_tag 1
  assert_contains "$RELEASE_ERRORS" \
    "git push --no-follow-tags origin refs/tags/$VERSION" "push command"
  assert_equals "$(origin_git rev-parse main)" \
    "$(fixture_git rev-parse "refs/tags/$VERSION")" "local tag kept"
}

scenario_release_nothing_to_bump() {
  setup_release
  bash "$FIXTURE_DIR/scripts/bump_version.sh" "$VERSION" > /dev/null || abort "could not bump"
  push_main "Bumped by hand"

  run_confirmed "$VERSION"

  assert_status 1
  assert_contains "$RELEASE_ERRORS" "must be tagged by hand" "reason"
  assert_on_branch main
  assert_local_branch
  assert_no_origin_branch
}

# The failed commit leaves the bump behind, which is not discarded.
scenario_release_stays_on_a_dirty_tree() {
  setup_release
  printf '#!/bin/sh\nexit 1\n' > "$FIXTURE_DIR/.git/hooks/pre-commit"
  chmod +x "$FIXTURE_DIR/.git/hooks/pre-commit"

  run_confirmed "$VERSION"

  assert_status 1
  assert_contains "$RELEASE_ERRORS" "nothing was discarded" "message"
  assert_on_branch "$BRANCH"
  assert_contains "$(cat "$FIXTURE_DIR/Makefile")" "VERSION?=$VERSION" "bump kept"
}

scenario_release_interrupted() {
  setup_release
  fixture_git checkout -q -b feature || abort "could not branch"
  : > "$STUB_DIR/interrupt_merge"

  run_confirmed "$VERSION"

  assert_status 130
  assert_on_branch feature
  assert_local_branch
}
