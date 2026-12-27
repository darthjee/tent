# The merge commit of the release PR in main and the wait for its CI.
#
# Globals used: none
# Functions used: query_once, retry_once, poll_until_settled (ci_wait.sh)

# Prints the merge commit of a merged PR, once it is known to be in
# origin/main. Returns 1 on any failure.
read_merge_commit() {
  local pr="$1" sha

  sha="$(query_once gh pr view "$pr" --json mergeCommit -q '.mergeCommit.oid // empty')" || {
    echo "Could not read the merge commit of the PR" >&2
    return 1
  }
  retry_once git fetch origin >&2 || {
    echo "Could not fetch origin" >&2
    return 1
  }
  git merge-base --is-ancestor "$sha" origin/main || {
    echo "The merge commit $sha is not in origin/main" >&2
    return 1
  }

  printf '%s\n' "$sha"
}

# Waits for the merge commit to be green. main may move on meanwhile.
wait_for_main_checks() {
  local sha="$1"

  poll_until_settled "$sha"
}
