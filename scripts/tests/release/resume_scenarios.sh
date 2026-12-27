# Scenarios of the start-up checks of release.sh: resuming an open release PR.
#
# Globals used: FIXTURE_DIR, STUB_DIR, VERSION, BRANCH, RELEASE_OUTPUT,
#   RELEASE_ERRORS
# Functions used: assertions.sh, fixture.sh, ci_stubs.sh, release_stubs.sh,
#   fixture_version (bump_scenarios.sh)

PR_URL_7="https://github.com/darthjee/tent/pull/7"

# A line of gh pr list: pr_line <number> <branch> <head> [cross] [merge commit].
pr_line() {
  printf '%s|https://github.com/darthjee/tent/pull/%s|%s|%s|%s|%s\n' \
    "$1" "$1" "$2" "$3" "${4:-false}" "${5:--}"
}

# A release of the version stopped with its PR open, listed by gh.
leave_open_pr() {
  local version="${1:-$VERSION}" branch head

  branch="release/project-$version"
  run_release $'n\n' "$version"
  assert_status 6
  head="$(origin_git rev-parse "refs/heads/$branch")" || abort "no $branch on origin"
  respond open_prs 0 "$(pr_line 7 "$branch" "$head")"
}

calls_to() {
  grep -c "^$1" "$STUB_DIR/gh.log"
}

assert_resumed() {
  assert_released "$1"
  assert_contains "$RELEASE_OUTPUT" "Resuming $PR_URL_7" "output"
  assert_equals 1 "$(calls_to 'pr create')" "PRs created"
}

scenario_resume_open_pr() {
  setup_release
  leave_open_pr

  run_confirmed "$VERSION"

  assert_resumed "$VERSION"
}

scenario_resume_open_pr_by_increment() {
  local current expected

  setup_release
  current="$(fixture_version)"
  expected="${current%.*}.$((${current##*.} + 1))"
  leave_open_pr "$expected"

  run_confirmed patch

  assert_resumed "$expected"
}

scenario_resume_without_a_local_branch() {
  setup_release
  leave_open_pr
  fixture_git branch -q -D "$BRANCH" || abort "could not delete the branch"

  run_confirmed "$VERSION"

  assert_resumed "$VERSION"
  [[ "$RELEASE_ERRORS" != *Warning:* ]] || fail "warned: $RELEASE_ERRORS"
}

scenario_resume_started_on_the_release_branch() {
  setup_release
  leave_open_pr
  fixture_git checkout -q "$BRANCH" || abort "could not switch"

  run_confirmed "$VERSION"

  assert_status 0
  assert_tagged
  assert_no_local_branch
  assert_no_origin_branch
  assert_equals "$(origin_git rev-parse main)" "$(fixture_git rev-parse HEAD)" "commit"
  ! fixture_git symbolic-ref --quiet HEAD > /dev/null || fail "not detached"
}

scenario_resume_keeps_a_local_branch_ahead() {
  local ahead

  setup_release
  leave_open_pr
  ahead="$(fixture_git commit-tree "$BRANCH^{tree}" -p "$BRANCH" -m "Not pushed")" \
    || abort "could not commit"
  fixture_git update-ref "refs/heads/$BRANCH" "$ahead" || abort "could not move the branch"

  run_confirmed "$VERSION"

  assert_status 0
  assert_tagged
  assert_no_origin_branch
  assert_contains "$RELEASE_ERRORS" "it was kept" "warning"
  assert_equals "$ahead" "$(fixture_git rev-parse "refs/heads/$BRANCH")" "branch kept"
}

scenario_resume_restores_the_starting_branch_on_a_stop() {
  setup_release
  leave_open_pr
  fixture_git checkout -q -b feature || abort "could not branch"

  run_release $'n\n' "$VERSION"

  assert_status 6
  assert_on_branch feature
  assert_contains "$RELEASE_ERRORS" "PR: $PR_URL_7" "PR URL"
}

scenario_resume_open_pr_of_another_version() {
  setup_release
  respond open_prs 0 "$(pr_line 8 release/project-9.9.9 abc123)" \
    "$(pr_line 7 "$BRANCH" def456)"

  run_confirmed "$VERSION"

  assert_status 1
  assert_contains "$RELEASE_ERRORS" "pull/8 (9.9.9)" "URL"
  assert_untouched
  assert_equals 0 "$(calls_to 'pr merge')" "merges"
}

scenario_resume_ignores_forks_and_other_branches() {
  setup_release
  respond open_prs 0 "$(pr_line 8 release/project-9.9.9 abc123 true)" \
    "$(pr_line 9 "$BRANCH" abc123 true)" \
    "$(pr_line 10 release/project-9.9.9-rc1 abc123)" \
    "$(pr_line 11 feature abc123)"

  run_confirmed "$VERSION"

  assert_released
  assert_equals 1 "$(calls_to 'pr create')" "PRs created"
}

scenario_resume_stale_pr_below_a_tag() {
  setup_release
  leave_open_pr
  origin_git tag 100.0.0 main || abort "could not tag"

  run_confirmed "$VERSION"

  assert_status 2
  assert_contains "$RELEASE_ERRORS" "not higher than the tag 100.0.0" "reason"
  assert_equals 0 "$(calls_to 'pr merge')" "merges"
  assert_no_tag
}

scenario_resume_dry_run() {
  local head

  setup_release
  leave_open_pr
  head="$(fixture_git rev-parse HEAD)"

  run_release "" "$VERSION" --dry-run

  assert_status 0
  assert_contains "$RELEASE_OUTPUT" "would resume the PR of $VERSION at $PR_URL_7" "report"
  assert_equals "$head" "$(fixture_git rev-parse HEAD)" "commit"
  assert_equals 0 "$(calls_to 'pr merge')" "merges"
  assert_origin_branch
  assert_no_tag
}

scenario_resume_failed_list_query() {
  setup_release
  respond open_prs 1 "$(pr_line 7 "$BRANCH" abc123)"

  run_confirmed "$VERSION"

  assert_status 1
  assert_contains "$RELEASE_ERRORS" "Could not list the pull requests" "reason"
  assert_equals 3 "$(calls_of open_prs)" "attempts"
  assert_untouched
}
