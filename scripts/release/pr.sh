# The release pull request. For now, only the wait for its CI.
#
# Globals used: CI_STOP_CODE, CI_GREEN_ALLOWED (ci_wait.sh)
# Globals set: CI_WATCHED_PR, CI_STOP_CODE, CI_GREEN_ALLOWED
# Functions used: poll_until_settled (ci_wait.sh)

# Guard of the PR wait: checks that the PR can still be merged at the watched
# sha. Returns 1 for a failed query.
pr_guard() {
  local sha="$1" line state draft head mergeable

  line="$(gh pr view "$CI_WATCHED_PR" --json state,isDraft,headRefOid,mergeable \
    -q '[.state, .isDraft, .headRefOid, .mergeable] | @tsv')" || return 1
  IFS=$'\t' read -r state draft head mergeable <<< "$line"
  [[ -n "$state" && -n "$draft" && -n "$head" && -n "$mergeable" ]] || return 1

  if [[ "$state" == "MERGED" ]]; then
    echo "The PR was merged outside the script" >&2
    CI_STOP_CODE=5
  elif [[ "$state" == "CLOSED" ]]; then
    echo "The PR is closed" >&2
    CI_STOP_CODE=5
  elif [[ "$draft" == "true" ]]; then
    echo "The PR is a draft" >&2
    CI_STOP_CODE=5
  elif [[ "$head" != "$sha" ]]; then
    echo "The PR head moved from $sha to $head; run again to resume" >&2
    CI_STOP_CODE=5
  elif [[ "$mergeable" == "CONFLICTING" ]]; then
    echo "The PR has conflicts" >&2
    CI_STOP_CODE=4
  elif [[ "$mergeable" != "MERGEABLE" ]]; then
    CI_GREEN_ALLOWED=0
  fi
}

# Waits for the PR head to be green and mergeable.
wait_for_pr_checks() {
  local pr="$1" sha="$2"

  CI_WATCHED_PR="$pr"
  poll_until_settled "$sha" pr_guard
}
