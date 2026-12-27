# Assertions. Each one records its failure in FAILURES_FILE, since a scenario
# cannot rely on set -e to stop it.
#
# Globals used: FAILURES_FILE

fail() {
  echo "     $1" >> "$FAILURES_FILE"
}

assert_equals() {
  local expected="$1" actual="$2" message="$3"

  [[ "$expected" == "$actual" ]] || fail "$message: expected '$expected', got '$actual'"
}

assert_contains() {
  local text="$1" part="$2" message="$3"

  [[ "$text" == *"$part"* ]] || fail "$message: '$part' not found in '$text'"
}

# The file has a line exactly equal to the given one.
assert_line() {
  local file="$1" line="$2"

  grep -qxF -- "$line" "$file" || fail "line not found in ${file##*/}: $line"
}
