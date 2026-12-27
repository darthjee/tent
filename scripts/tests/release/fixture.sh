# Fixture: a copy of scripts/ and of the files the version bump writes, with its
# own HOME and git identity. The real checkout is only read.
#
# Globals used: REPO_DIR, SCENARIO_DIR
# Globals set: HOME, FIXTURE_DIR, SNAPSHOT_DIR, ORIGIN_DIR
# Functions used: fail (assertions.sh)

BUMPED_FILES=(
  README.md
  docs/guides/tent/README.md
  Makefile
  source/composer.json
)

# Ends the scenario when the fixture cannot be built.
abort() {
  fail "fixture: $1"
  exit 1
}

setup_fixture() {
  local file

  export HOME="$SCENARIO_DIR/home"
  FIXTURE_DIR="$SCENARIO_DIR/repository"
  SNAPSHOT_DIR="$SCENARIO_DIR/snapshot"

  mkdir -p "$HOME" "$FIXTURE_DIR" || abort "could not create the directories"
  printf '[user]\n  name = Release Test\n  email = release-test@example.com\n' \
    > "$HOME/.gitconfig" || abort "could not write the git identity"

  cp -R "$REPO_DIR/scripts" "$FIXTURE_DIR/scripts" || abort "could not copy scripts/"

  for file in "${BUMPED_FILES[@]}"; do
    mkdir -p "$FIXTURE_DIR/$(dirname "$file")" || abort "could not create the directory of $file"
    cp "$REPO_DIR/$file" "$FIXTURE_DIR/$file" || abort "could not copy $file"
  done
}

# Makes the fixture a repository with a commit on main, pushed to a local bare
# repository as origin.
create_origin() {
  ORIGIN_DIR="$SCENARIO_DIR/origin.git"

  git init -q --bare "$ORIGIN_DIR" || abort "could not create origin"
  git init -q "$FIXTURE_DIR" || abort "could not create the repository"
  git -C "$FIXTURE_DIR" symbolic-ref HEAD refs/heads/main || abort "could not name the branch"
  git -C "$FIXTURE_DIR" add -A || abort "could not add the files"
  git -C "$FIXTURE_DIR" commit -q -m "Initial commit" || abort "could not commit"
  git -C "$FIXTURE_DIR" remote add origin "$ORIGIN_DIR" || abort "could not add origin"
  git -C "$FIXTURE_DIR" push -q origin main || abort "could not push main"
}

# Prints a new commit on top of HEAD, on no branch.
loose_commit() {
  git -C "$FIXTURE_DIR" commit-tree 'HEAD^{tree}' -p HEAD -m "$1"
}

# Removes from a fixture file every line matching the pattern.
remove_lines() {
  local file="$FIXTURE_DIR/$1" pattern="$2"

  grep -v -- "$pattern" "$file" > "$SCENARIO_DIR/filtered"
  cat "$SCENARIO_DIR/filtered" > "$file" || abort "could not edit $1"
}

# Records the current state of the bumped files, for assert_nothing_written.
take_snapshot() {
  local file

  for file in "${BUMPED_FILES[@]}"; do
    [[ -f "$FIXTURE_DIR/$file" ]] || continue
    mkdir -p "$SNAPSHOT_DIR/$(dirname "$file")" || abort "could not create the snapshot"
    cp "$FIXTURE_DIR/$file" "$SNAPSHOT_DIR/$file" || abort "could not snapshot $file"
  done
}

assert_nothing_written() {
  local file

  for file in "${BUMPED_FILES[@]}"; do
    [[ -f "$SNAPSHOT_DIR/$file" ]] || continue
    cmp -s "$SNAPSHOT_DIR/$file" "$FIXTURE_DIR/$file" || fail "$file was written"
  done
}
