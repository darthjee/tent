# Queries, one-off retries and the poll loop shared by both CI waits.
#
# Functions return their code and never exit, printing the reasons to stderr:
# 0 green, 1 repeated query failures, 3 CI failed, 5 timed out, or the code the
# guard of the loop asks for. set -e is off inside a function called from a
# condition, so every error is handled explicitly.
#
# Globals used: none
# Globals set: CI_POLL_SECONDS, CI_POLL_LIMIT, CI_MISSING_LIMIT,
#   CI_FAILURE_LIMIT, CI_QUERY_ATTEMPTS, CI_QUERY_SECONDS, CI_STOP_CODE,
#   CI_GREEN_ALLOWED
# Functions used: classify_checks (checks.sh)

CI_POLL_SECONDS=30
# Timeouts count the intervals slept: 45 and 10 minutes.
CI_POLL_LIMIT=90
CI_MISSING_LIMIT=20
CI_FAILURE_LIMIT=10
CI_QUERY_ATTEMPTS=3
CI_QUERY_SECONDS=10

# Runs a command until it exits 0. Returns 1 when every attempt fails.
retry_once() {
  local attempt=1

  while ! "$@"; do
    [[ $attempt -lt $CI_QUERY_ATTEMPTS ]] || return 1
    attempt=$((attempt + 1))
    sleep "$CI_QUERY_SECONDS"
  done
}

# Prints the output of a command, failing without printing anything when it
# exits non-zero or prints nothing.
non_empty_output() {
  local output

  output="$("$@")" || return 1
  [[ -n "$output" ]] || return 1
  printf '%s\n' "$output"
}

# Runs a one-off query, printing its output. A non-zero exit or an empty output
# is a failed attempt. Returns 1 when every attempt fails.
query_once() {
  retry_once non_empty_output "$@"
}

# Prints the check runs and commit statuses of a commit, as classify_checks
# reads them. If either query fails it prints nothing and returns 1.
commit_checks() {
  local sha="$1" runs statuses

  runs="$(gh api --paginate "repos/{owner}/{repo}/commits/$sha/check-runs?per_page=100" \
    -q '.check_runs[] | ["check:" + .app.slug, (if .status == "completed" then .conclusion else "pending" end), .name] | @tsv')" \
    || return 1
  statuses="$(gh api --paginate "repos/{owner}/{repo}/commits/$sha/status?per_page=100" \
    -q '.statuses[] | ["status", .state, .context] | @tsv')" \
    || return 1

  [[ -z "$runs" ]] || printf '%s\n' "$runs"
  [[ -z "$statuses" ]] || printf '%s\n' "$statuses"
}

# Prints the verdict and the names of a classification to stderr.
report_checks() {
  local result="$1" verdict names=""

  verdict="${result%%$'\n'*}"
  [[ "$result" != *$'\n'* ]] || names="${result#*$'\n'}"

  printf 'CI: %s\n' "$verdict" >&2
  [[ -z "$names" ]] || printf '%s\n' "$names" | sed 's/^/  - /' >&2
}

# Polls the checks of a commit until they settle.
#
# The optional guard is called with the sha first on each poll. It returns
# non-zero for a failed query. Otherwise it may set CI_STOP_CODE, to stop the
# wait with that code, and CI_GREEN_ALLOWED to 0, to keep polling when green.
poll_until_settled() {
  local sha="$1" guard="${2:-}"
  local intervals=0 failures=0 polled lines result verdict previous=""

  while true; do
    CI_STOP_CODE=""
    CI_GREEN_ALLOWED=1
    polled=1

    if [[ -n "$guard" ]]; then
      "$guard" "$sha" || polled=0
    fi
    if [[ $polled -eq 1 && -n "$CI_STOP_CODE" ]]; then
      return "$CI_STOP_CODE"
    fi
    if [[ $polled -eq 1 ]]; then
      lines="$(commit_checks "$sha")" || polled=0
    fi

    if [[ $polled -eq 1 ]]; then
      failures=0
      result="$(printf '%s' "$lines" | classify_checks)"
      verdict="${result%%$'\n'*}"
      if [[ "$result" != "$previous" ]]; then
        report_checks "$result"
        previous="$result"
      fi

      case "$verdict" in
        red)
          echo "CI failed on $sha" >&2
          return 3
          ;;
        green)
          [[ "$CI_GREEN_ALLOWED" != 1 ]] || return 0
          ;;
        missing)
          if [[ $intervals -ge $CI_MISSING_LIMIT ]]; then
            echo "The test-and-release check never appeared on $sha" >&2
            return 5
          fi
          ;;
      esac
    else
      failures=$((failures + 1))
      if [[ $failures -ge $CI_FAILURE_LIMIT ]]; then
        echo "The CI queries failed $failures times in a row" >&2
        return 1
      fi
    fi

    if [[ $intervals -ge $CI_POLL_LIMIT ]]; then
      echo "Timed out waiting for CI on $sha" >&2
      return 5
    fi
    sleep "$CI_POLL_SECONDS"
    intervals=$((intervals + 1))
  done
}
