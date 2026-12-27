# What an earlier run left behind, read from the tags and the release PRs: a
# version already released, one merged but not tagged and an open PR. Only PRs
# with base main, from this repository and with a release branch name count.
#
# Globals used: RELEASE_VERSION, VERSION_ARGUMENT
# Globals set: PR_URL, PR_NUMBER, PR_HEAD
# Functions used: retry_once, commit_checks, report_checks (ci_wait.sh),
#   classify_checks (checks.sh), remote_tag_commit, version_greater (tags.sh),
#   parse_release_branch, release_branch_name (summary.sh)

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

is_explicit_version() {
  [[ "$VERSION_ARGUMENT" != "major" && "$VERSION_ARGUMENT" != "minor" \
    && "$VERSION_ARGUMENT" != "patch" ]]
}

# For an explicit version that has a tag: exits 0 when the tag is on the merge
# commit of its release PR, and returns 1 for any other tag, or a failed query.
# The PR is looked up by its branch, so that old releases are still found.
check_already_released() {
  local tagged lines version number url head merge

  is_explicit_version || return 0
  tagged="$(remote_tag_commit "$RELEASE_VERSION")"
  [[ -n "$tagged" ]] || return 0

  lines="$(list_release_prs --state merged \
    --head "$(release_branch_name "$RELEASE_VERSION")")" || return 1
  while IFS=$'\t' read -r version number url head merge; do
    if [[ "$version" == "$RELEASE_VERSION" && "$merge" == "$tagged" ]]; then
      echo "$RELEASE_VERSION is already released: $url"
      exit 0
    fi
  done <<< "$lines"

  echo "The tag $RELEASE_VERSION is on $tagged, which is not the merge commit of a release PR" >&2
  return 1
}

# Prints how to finish by hand a release whose merge commit is green. A local
# tag is left by a failed tag push.
print_tag_commands() {
  local version="$1" sha="$2" push local_commit

  push="git push --no-follow-tags origin refs/tags/$version"
  if ! git show-ref --verify --quiet "refs/tags/$version"; then
    echo "CI is green. Finish the release with:" >&2
    echo "  git fetch origin && git tag $version $sha && $push" >&2
    return 0
  fi

  local_commit="$(git rev-parse --verify "refs/tags/$version^{commit}")" || local_commit="an unknown object"
  if [[ "$local_commit" == "$sha" ]]; then
    echo "CI is green and the local tag is there. Push it with:" >&2
    echo "  $push" >&2
  else
    echo "CI is green, but the local tag $version is on $local_commit, not on $sha" >&2
  fi
}

# Checks the CI of the merge commit once and prints what can be done. A failed
# query is not green, so no tag command is printed for it.
report_untagged() {
  local version="$1" sha="$2" lines result=""

  echo "$version was merged but not tagged (merge commit $sha)" >&2
  if lines="$(retry_once commit_checks "$sha")"; then
    result="$(printf '%s' "$lines" | classify_checks)"
  fi

  if [[ "$result" == "green" ]]; then
    print_tag_commands "$version" "$sha"
    return 0
  fi

  if [[ -n "$result" ]]; then
    report_checks "$result"
  else
    echo "CI: could not be queried" >&2
  fi
  echo "Re-run CI on that commit and run this again, or release a version higher than $version explicitly" >&2
}

# Looks at the highest merged release. Returns 1 when it has no tag, unless an
# explicit higher version is skipping it, or when the query fails.
check_untagged_release() {
  local lines version number url head merge highest="" sha=""

  lines="$(list_release_prs --state merged --limit 200)" || return 1
  while IFS=$'\t' read -r version number url head merge; do
    [[ -n "$version" ]] || continue
    if [[ -z "$highest" ]] || version_greater "$version" "$highest"; then
      highest="$version"
      sha="$merge"
    fi
  done <<< "$lines"

  [[ -n "$highest" && -z "$(remote_tag_commit "$highest")" ]] || return 0

  if is_explicit_version && version_greater "$RELEASE_VERSION" "$highest"; then
    echo "Warning: $highest was merged but not tagged; it is being skipped" >&2
    return 0
  fi
  report_untagged "$highest" "$sha"
  return 1
}
