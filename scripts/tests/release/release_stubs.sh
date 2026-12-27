# Helpers that run the whole release.sh in the fixture, against the stubs and
# the bare origin, and read the result.
#
# Globals used: FIXTURE_DIR, SCENARIO_DIR, ORIGIN_DIR, STUB_DIR, PASSED_RUN,
#   PASSED_STATUS
# Globals set: RELEASE_STATUS, RELEASE_OUTPUT, RELEASE_ERRORS
# Functions used: assertions.sh, abort, create_origin (fixture.sh),
#   setup_stubs, respond (ci_stubs.sh)

VERSION=9.8.7
BRANCH="release/project-$VERSION"

# A repository on main with its origin, and green CI.
setup_release() {
  create_origin
  setup_stubs
  respond check_runs 0 "$PASSED_RUN"
  respond statuses 0 "$PASSED_STATUS"
}

# Runs release.sh from outside the repository: run_release <stdin> [argument...]
run_release() {
  printf '%s' "$1" > "$SCENARIO_DIR/input"
  shift
  (
    cd "$SCENARIO_DIR" || exit 99
    STUB_DIR="$STUB_DIR" ORIGIN_DIR="$ORIGIN_DIR" \
      PATH="$FIXTURE_DIR/scripts/tests/release/stubs:$PATH" \
      "$BASH" "$FIXTURE_DIR/scripts/release.sh" "$@" < "$SCENARIO_DIR/input"
  ) > "$SCENARIO_DIR/output" 2> "$SCENARIO_DIR/errors"
  RELEASE_STATUS=$?
  RELEASE_OUTPUT="$(cat "$SCENARIO_DIR/output")"
  RELEASE_ERRORS="$(cat "$SCENARIO_DIR/errors")"
}

# Both confirmations answered with yes.
run_confirmed() {
  run_release $'y\ny\n' "$@"
}

assert_status() {
  assert_equals "$1" "$RELEASE_STATUS" "exit status ($RELEASE_ERRORS)"
}

fixture_git() {
  git -C "$FIXTURE_DIR" "$@"
}

origin_git() {
  git --git-dir="$ORIGIN_DIR" "$@"
}

# Commits everything in the fixture on main and pushes it.
push_main() {
  fixture_git add -A || abort "could not add"
  fixture_git commit -q --allow-empty -m "$1" || abort "could not commit"
  fixture_git push -q origin main || abort "could not push main"
}

assert_on_branch() {
  assert_equals "$1" "$(fixture_git symbolic-ref --quiet --short HEAD)" "current branch"
}

assert_local_branch() {
  fixture_git show-ref --verify --quiet "refs/heads/$BRANCH" || fail "no local $BRANCH"
}

assert_no_local_branch() {
  ! fixture_git show-ref --verify --quiet "refs/heads/$BRANCH" || fail "local $BRANCH exists"
}

assert_origin_branch() {
  origin_git show-ref --verify --quiet "refs/heads/$BRANCH" || fail "no $BRANCH on origin"
}

assert_no_origin_branch() {
  ! origin_git show-ref --verify --quiet "refs/heads/$BRANCH" || fail "$BRANCH is on origin"
}

assert_no_tag() {
  ! origin_git show-ref --verify --quiet "refs/tags/$VERSION" || fail "tag on origin"
}

# The tag is on the merge commit, at the tip of main.
assert_tagged() {
  assert_equals "$(origin_git rev-parse refs/heads/main)" \
    "$(origin_git rev-parse "refs/tags/${1:-$VERSION}^{commit}" 2>&1)" "tagged commit"
}

assert_released() {
  assert_status 0
  assert_tagged "${1:-$VERSION}"
  assert_equals "Bump version to ${1:-$VERSION} (#7)" \
    "$(origin_git log -1 --format=%s main)" "squash subject"
  assert_on_branch main
  assert_equals "" "$(fixture_git branch --list 'release/*')" "local release branches"
  assert_equals "" "$(origin_git branch --list 'release/*')" "release branches on origin"
}

# Nothing was pushed nor any PR created, and no release branch is left.
assert_untouched() {
  assert_no_local_branch
  assert_no_origin_branch
  assert_no_tag
  assert_equals 0 "$(grep -c '^pr create' "$STUB_DIR/gh.log")" "PRs created"
}
