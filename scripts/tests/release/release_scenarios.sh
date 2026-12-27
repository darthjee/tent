# Scenarios of release.sh: arguments, preflight and versions.
#
# Globals used: FIXTURE_DIR, STUB_DIR, VERSION, RELEASE_OUTPUT, RELEASE_ERRORS
# Functions used: assertions.sh, release_stubs.sh

scenario_release_usage() {
  local argument

  setup_release
  for argument in "" --help "bad --unknown --help"; do
    # shellcheck disable=SC2086
    run_release "" $argument
    assert_status 0
    assert_contains "$RELEASE_OUTPUT" "Usage: scripts/release.sh" "'$argument'"
    assert_contains "$RELEASE_OUTPUT" "including the one before the tag" "'$argument'"
  done
  assert_equals "" "$(cat "$STUB_DIR/gh.log")" "gh calls"
}

scenario_release_bad_arguments() {
  local arguments

  setup_release
  for arguments in --yes "$VERSION --force" "$VERSION $VERSION" "v$VERSION" \
    9.08.7 09.8.7 9.8 latest -h; do
    # shellcheck disable=SC2086
    run_release "" $arguments
    assert_status 2
  done
  assert_untouched
}

scenario_release_version_not_higher_than_the_tags() {
  local tag

  setup_release
  # Compared as numbers: 9.10.0 is higher than 9.9.0, and 08 is not octal.
  for tag in 1.0.0 9.9.0 9.10.0 9.08.0 v99.0.0 100.0; do
    origin_git tag "$tag" main || abort "could not tag"
  done

  run_confirmed 9.9.5
  assert_status 2
  assert_contains "$RELEASE_ERRORS" "not higher than the tag 9.10.0" "9.9.5"

  # An existing tag with no release PR is not "already released".
  run_confirmed 9.10.0
  assert_status 1
  assert_contains "$RELEASE_ERRORS" "not the merge commit of a release PR" "9.10.0"
  assert_no_origin_branch
}

scenario_release_dirty_tree() {
  setup_release
  echo "change" >> "$FIXTURE_DIR/README.md"

  run_confirmed "$VERSION"
  assert_status 1
  assert_contains "$RELEASE_ERRORS" "not clean" "modified file"

  fixture_git checkout -q -- README.md || abort "could not discard"
  echo "new" > "$FIXTURE_DIR/untracked"
  run_confirmed "$VERSION"
  assert_status 1
  assert_contains "$RELEASE_ERRORS" "untracked" "untracked file"
  assert_untouched
}

scenario_release_gh_not_authenticated() {
  setup_release
  : > "$STUB_DIR/auth_fails"

  run_confirmed "$VERSION"

  assert_status 1
  assert_contains "$RELEASE_ERRORS" "not authenticated" "reason"
  assert_untouched
}
