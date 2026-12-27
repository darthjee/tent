# Scenarios of release.sh: the happy path, the increments, the dry run and the
# restore of the starting commit.
#
# Globals used: FIXTURE_DIR, STUB_DIR, VERSION, BRANCH, PASSED_RUN,
#   PASSED_STATUS, RELEASE_OUTPUT, RELEASE_ERRORS
# Functions used: assertions.sh, fixture.sh, ci_stubs.sh, release_stubs.sh,
#   fixture_version (bump_scenarios.sh)

scenario_release_happy_path() {
  local head

  setup_release
  origin_git tag 1.0.0 main || abort "could not tag"
  push_main "Work since the last tag"
  fixture_git checkout -q -b feature || abort "could not branch"
  # Neither may turn the tag into a signed or annotated one.
  fixture_git config tag.gpgSign true
  fixture_git config tag.forceSignAnnotated true

  run_confirmed "$VERSION"

  assert_status 0
  assert_on_branch feature
  fixture_git checkout -q main || abort "could not switch"
  assert_released
  assert_equals commit "$(origin_git cat-file -t "refs/tags/$VERSION")" "lightweight tag"
  head="$(fixture_git rev-parse "refs/tags/$VERSION")"
  assert_contains "$(origin_git show "$head:README.md")" "**Current Version:** [$VERSION]" "bump"
  assert_contains "$RELEASE_OUTPUT" "Previous tag: 1.0.0" "summary"
  assert_contains "$RELEASE_OUTPUT" "Work since the last tag" "commits"
  assert_contains "$RELEASE_OUTPUT" "https://github.com/darthjee/tent/pull/7" "PR URL"
  assert_contains "$RELEASE_OUTPUT" \
    "https://app.circleci.com/pipelines/github/darthjee/tent" "pipelines URL"
  assert_contains "$(cat "$STUB_DIR/gh.log")" \
    "pr create --base main --head $BRANCH --title Bump version to $VERSION --body Version: $VERSION" \
    "PR creation"
  assert_contains "$(cat "$STUB_DIR/gh.log")" "Previous tag: 1.0.0" "PR body"
}

scenario_release_yes_without_earlier_tag() {
  setup_release

  run_release "" --yes "$VERSION"

  assert_released
  assert_contains "$RELEASE_OUTPUT" "There is no earlier tag" "summary"
}

scenario_release_previous_tag_not_available_locally() {
  local sha

  setup_release
  sha="$(loose_commit "Elsewhere")" || abort "could not commit"
  fixture_git push -q origin "$sha:refs/heads/other" || abort "could not push"
  origin_git tag 1.0.0 "$sha" || abort "could not tag"
  origin_git update-ref -d refs/heads/other || abort "could not delete"
  fixture_git update-ref -d refs/remotes/origin/other || abort "could not delete"
  fixture_git reflog expire --expire=now --all
  fixture_git prune --expire=now || abort "could not prune"

  run_release "" "$VERSION" --yes

  assert_released
  assert_contains "$RELEASE_OUTPUT" "Warning: the commit of tag 1.0.0" "warning"
}

# The increments count from origin/main, not from the local checkout.
scenario_release_increments() {
  local increment current major minor patch expected

  setup_release
  for increment in patch minor major; do
    fixture_git pull -q origin main || abort "could not pull"
    current="$(fixture_version)"
    IFS=. read -r major minor patch <<< "$current"
    case "$increment" in
      patch) expected="$major.$minor.$((patch + 1))" ;;
      minor) expected="$major.$((minor + 1)).0" ;;
      major) expected="$((major + 1)).0.0" ;;
    esac
    setup_stubs
    respond check_runs 0 "$PASSED_RUN"
    respond statuses 0 "$PASSED_STATUS"

    run_release "" "$increment" --yes

    assert_released "$expected"
  done
}

scenario_release_dry_run() {
  local main

  setup_release
  main="$(origin_git rev-parse main)"

  run_release "" "$VERSION" --dry-run

  assert_status 0
  assert_on_branch main
  assert_local_branch
  assert_equals "Bump version to $VERSION" \
    "$(fixture_git log -1 --format=%s "$BRANCH")" "commit"
  assert_equals "$main" "$(origin_git rev-parse main)" "main on origin"
  assert_no_origin_branch
  assert_no_tag
  assert_equals 0 "$(grep -cE '^pr (create|view|merge)' "$STUB_DIR/gh.log")" "PR calls"

  run_confirmed "$VERSION"

  assert_status 1
  assert_contains "$RELEASE_ERRORS" "already exists locally" "leftover branch"
  assert_local_branch
  assert_no_origin_branch
}

scenario_release_branch_on_origin() {
  setup_release
  fixture_git push -q origin "main:refs/heads/$BRANCH" || abort "could not push"

  run_confirmed "$VERSION"

  assert_status 1
  assert_contains "$RELEASE_ERRORS" "already exists on origin" "reason"
  assert_no_local_branch
  assert_on_branch main
}

scenario_release_restores_a_detached_head() {
  local start

  setup_release
  start="$(fixture_git rev-parse HEAD)"
  push_main "Later work"
  fixture_git checkout -q --detach "$start" || abort "could not detach"

  run_release "" "$VERSION" --dry-run

  assert_status 0
  assert_equals "$start" "$(fixture_git rev-parse HEAD)" "commit"
  ! fixture_git symbolic-ref --quiet HEAD > /dev/null || fail "not detached"
}
