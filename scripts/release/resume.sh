# What an earlier run left behind: the release PRs, read with gh. Only PRs with
# base main, from this repository and with a release branch name count.
#
# Globals used: RELEASE_VERSION
# Globals set: PR_URL, PR_NUMBER, PR_HEAD
# Functions used: retry_once (ci_wait.sh), parse_release_branch (summary.sh)

# Prints the PRs of gh pr list, one per line:
#
#   number<TAB>url<TAB>branch<TAB>head<TAB>cross repository<TAB>merge commit
#
# A missing merge commit is "-", as read collapses consecutive tabs. It prints
# only when the query succeeds, so a retried attempt leaves no partial lines.
query_prs() {
  local lines

  lines="$(gh pr list --base main "$@" \
    --json number,url,headRefName,headRefOid,isCrossRepository,mergeCommit \
    -q '.[] | [.number, .url, .headRefName, .headRefOid, .isCrossRepository, (.mergeCommit.oid // "-")] | @tsv')" \
    || return 1
  [[ -z "$lines" ]] || printf '%s\n' "$lines"
}

# Reads the lines of query_prs and prints the release PRs among them:
#
#   version<TAB>number<TAB>url<TAB>head<TAB>merge commit
#
# Forks and other branch names are dropped here, not in -q.
filter_release_prs() {
  local number url branch head cross merge version

  while IFS=$'\t' read -r number url branch head cross merge; do
    [[ -n "$number" && "$cross" == "false" ]] || continue
    version="$(parse_release_branch "$branch")" || continue
    printf '%s\t%s\t%s\t%s\t%s\n' "$version" "$number" "$url" "$head" "$merge"
  done
}

# Prints the release PRs matching the gh pr list arguments. An empty list is a
# valid answer; returns 1 when the query keeps failing.
list_release_prs() {
  local lines

  lines="$(retry_once query_prs "$@")" || {
    echo "Could not list the pull requests" >&2
    return 1
  }
  printf '%s\n' "$lines" | filter_release_prs
}

# Looks for open release PRs. When there is one for RELEASE_VERSION, sets
# PR_URL, PR_NUMBER and PR_HEAD. Returns 1 when there is one for any other
# version, listing those, or the query fails.
check_open_pr() {
  local lines version number url head merge
  local found_number="" found_url="" found_head="" others=""

  lines="$(list_release_prs --state open --limit 100)" || return 1
  while IFS=$'\t' read -r version number url head merge; do
    [[ -n "$version" ]] || continue
    if [[ "$version" == "$RELEASE_VERSION" ]]; then
      found_number="$number"
      found_url="$url"
      found_head="$head"
    else
      others="${others}  ${url} (${version})"$'\n'
    fi
  done <<< "$lines"

  if [[ -n "$others" ]]; then
    echo "There is an open release PR for another version; merge or close it first:" >&2
    printf '%s' "$others" >&2
    return 1
  fi

  PR_NUMBER="$found_number"
  PR_URL="$found_url"
  PR_HEAD="$found_head"
}
