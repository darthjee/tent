# Helpers of the stubbed gh and sleep: they write the responses, run a wait with
# the stubs first in PATH and read the logs.
#
# Globals used: FIXTURE_DIR, SCENARIO_DIR
# Globals set: STUB_DIR, WAIT_STATUS, WAIT_OUTPUT, WAIT_ERRORS
# Functions used: abort (fixture.sh)

# Starts with no response and empty logs. May be called again in a scenario.
setup_stubs() {
  STUB_DIR="$SCENARIO_DIR/stubs"
  rm -rf "$STUB_DIR"
  mkdir -p "$STUB_DIR" || abort "could not create the stub directory"
  : > "$STUB_DIR/gh.log"
  : > "$STUB_DIR/sleep.log"
}

# Adds the next response of a query: respond <query> <exit status> [line...].
# In a line, "|" stands for a tab.
respond() {
  local dir="$STUB_DIR/$1" status="$2" number=1 line
  shift 2

  mkdir -p "$dir" || abort "could not create $dir"
  while [[ -f "$dir/$number.status" ]]; do
    number=$((number + 1))
  done

  : > "$dir/$number.out"
  for line in "$@"; do
    printf '%s\n' "${line//|/$'\t'}" >> "$dir/$number.out"
  done
  echo "$status" > "$dir/$number.status"
}

# Adds the same response several times: repeat <times> <respond arguments>.
repeat() {
  local times="$1" count=0
  shift

  while [[ $count -lt $times ]]; do
    respond "$@"
    count=$((count + 1))
  done
}

# Runs a function of the release parts in a fresh bash, from the fixture,
# calling it from a condition as the release flow does.
run_wait() {
  # shellcheck disable=SC2016
  (
    cd "$FIXTURE_DIR" || exit 99
    STUB_DIR="$STUB_DIR" PATH="$FIXTURE_DIR/scripts/tests/release/stubs:$PATH" \
      "$BASH" -c '
        set -euo pipefail
        for part in checks ci_wait pr main_ci; do
          source "$0/$part.sh"
        done
        status=0
        "$@" || status=$?
        exit "$status"
      ' "$FIXTURE_DIR/scripts/release" "$@"
  ) > "$SCENARIO_DIR/output" 2> "$SCENARIO_DIR/errors"
  WAIT_STATUS=$?
  WAIT_OUTPUT="$(cat "$SCENARIO_DIR/output")"
  WAIT_ERRORS="$(cat "$SCENARIO_DIR/errors")"
}

# Number of calls made to a query.
calls_of() {
  local file="$STUB_DIR/$1/calls" count=0

  [[ ! -f "$file" ]] || count="$(wc -l < "$file")"
  echo $((count))
}

# The sleeps, as "<times>x<seconds>" for each run of equal durations.
sleeps() {
  uniq -c "$STUB_DIR/sleep.log" | awk '{ printf "%s%sx%s", sep, $1, $2; sep = " " }'
}
