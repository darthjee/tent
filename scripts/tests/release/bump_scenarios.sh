# Scenarios of scripts/bump_version.sh.
#
# Globals used: FIXTURE_DIR
# Functions used: assertions.sh, fixture.sh

# Runs the fixture's bump script, setting BUMP_STATUS and BUMP_OUTPUT.
run_bump() {
  BUMP_OUTPUT="$(bash "$FIXTURE_DIR/scripts/bump_version.sh" "$@" 2>&1)"
  BUMP_STATUS=$?
}

fixture_version() {
  grep -oE '\*\*Current Version:\*\* \[[0-9]+\.[0-9]+\.[0-9]+\]' "$FIXTURE_DIR/README.md" \
    | grep -oE '[0-9]+\.[0-9]+\.[0-9]+'
}

assert_bumped() {
  local version="$1" next="$2"
  local releases="https://github.com/darthjee/tent/releases/tag"

  assert_line "$FIXTURE_DIR/README.md" \
    "**Current Version:** [$version]($releases/$version)"
  assert_line "$FIXTURE_DIR/README.md" \
    "**Next Release:** [$next](https://github.com/darthjee/tent/compare/$version...main)"
  assert_line "$FIXTURE_DIR/docs/guides/tent/README.md" \
    "**Minimum version:** [$version]($releases/$version)"
  assert_line "$FIXTURE_DIR/Makefile" "VERSION?=$version"
  assert_contains "$(cat "$FIXTURE_DIR/source/composer.json")" \
    "\"version\": \"$version\"" "composer.json"
}

scenario_bump_explicit_version() {
  run_bump 9.8.7

  assert_equals 0 "$BUMP_STATUS" "exit status"
  assert_bumped 9.8.7 9.8.8
}

scenario_bump_without_argument() {
  local current next

  current="$(fixture_version)" || abort "could not read the current version"
  next="${current%.*}.$((${current##*.} + 1))"

  run_bump

  assert_equals 0 "$BUMP_STATUS" "exit status"
  assert_bumped "$next" "${next%.*}.$((${next##*.} + 1))"
}

scenario_bump_missing_file() {
  rm "$FIXTURE_DIR/source/composer.json" || abort "could not remove composer.json"
  take_snapshot

  run_bump 9.8.7

  assert_equals 1 "$BUMP_STATUS" "exit status"
  assert_contains "$BUMP_OUTPUT" "file not found: $FIXTURE_DIR/source/composer.json" "output"
  assert_nothing_written
}

scenario_bump_missing_pattern() {
  remove_lines Makefile '^VERSION?='
  take_snapshot

  run_bump 9.8.7

  assert_equals 1 "$BUMP_STATUS" "exit status"
  assert_contains "$BUMP_OUTPUT" "pattern not found in $FIXTURE_DIR/Makefile" "output"
  assert_nothing_written
}

# Without an argument, so the checks also come before reading the version.
scenario_bump_several_failures() {
  remove_lines README.md '\*\*Current Version:\*\*'
  remove_lines README.md '\*\*Next Release:\*\*'
  remove_lines Makefile '^VERSION?='
  rm "$FIXTURE_DIR/docs/guides/tent/README.md" || abort "could not remove the guide"
  take_snapshot

  run_bump

  assert_equals 1 "$BUMP_STATUS" "exit status"
  assert_contains "$BUMP_OUTPUT" \
    "pattern not found in $FIXTURE_DIR/README.md: \*\*Current Version" "output"
  assert_contains "$BUMP_OUTPUT" \
    "pattern not found in $FIXTURE_DIR/README.md: \*\*Next Release" "output"
  assert_contains "$BUMP_OUTPUT" "file not found: $FIXTURE_DIR/docs/guides/tent/README.md" "output"
  assert_contains "$BUMP_OUTPUT" "pattern not found in $FIXTURE_DIR/Makefile" "output"
  assert_nothing_written
}

scenario_bump_twice_with_the_same_version() {
  run_bump 9.8.7
  assert_equals 0 "$BUMP_STATUS" "first exit status"
  take_snapshot

  run_bump 9.8.7

  assert_equals 0 "$BUMP_STATUS" "second exit status"
  assert_nothing_written
}
