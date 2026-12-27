# The release, step by step.
#
# Globals used: RELEASE_DIR, HELP, VERSION_ARGUMENT, DRY_RUN
# Globals set: RELEASE_VERSION, PREVIOUS_TAG, RELEASE_BRANCH, PR_HEAD,
#   PR_NUMBER, PR_URL
# Functions used: parse_arguments, print_usage (args.sh), run_preflight
#   (preflight.sh), read_remote_tags, resolve_version, highest_tag,
#   version_greater (tags.sh), release_branch_name (summary.sh),
#   check_no_release_branch, remember_start, create_release_commit,
#   delete_release_branches (branch.sh), check_already_released,
#   check_untagged_release, check_open_pr (resume.sh),
#   open_release_pr, wait_for_pr_checks (pr.sh), print_summary (summary.sh),
#   confirm, merge_release_pr (merge.sh), read_merge_commit,
#   wait_for_main_checks (main_ci.sh), publish_tag (tags.sh)

# Sets RELEASE_VERSION and PREVIOUS_TAG. Returns 1 on any failure.
read_release_version() {
  read_remote_tags || return 1
  RELEASE_VERSION="$(resolve_version "$VERSION_ARGUMENT")" || return 1
  PREVIOUS_TAG="$(highest_tag)" || return 1
}

# Returns 2 when the version is not higher than every tag.
check_higher_than_tags() {
  if [[ -n "$PREVIOUS_TAG" ]] && ! version_greater "$RELEASE_VERSION" "$PREVIOUS_TAG"; then
    echo "Version $RELEASE_VERSION is not higher than the tag $PREVIOUS_TAG" >&2
    return 2
  fi
}

# Bumps on a new release branch and opens its PR, setting PR_HEAD. A dry run
# ends after the commit.
start_release() {
  check_no_release_branch "$RELEASE_BRANCH" || exit 1
  create_release_commit "$RELEASE_BRANCH" "$RELEASE_VERSION" || exit 1

  if [[ $DRY_RUN -eq 1 ]]; then
    echo "Dry run: $RELEASE_VERSION committed on $RELEASE_BRANCH; nothing was pushed"
    exit 0
  fi

  PR_HEAD="$(git rev-parse --verify HEAD)" || exit 1
  open_release_pr "$RELEASE_BRANCH" "$RELEASE_VERSION" "$PREVIOUS_TAG" || exit 1
}

# Takes up the open PR found by check_open_pr, with no new bump nor PR. A dry
# run only reports it.
resume_release() {
  if [[ $DRY_RUN -eq 1 ]]; then
    echo "Dry run: a run would resume the PR of $RELEASE_VERSION at $PR_URL; nothing was changed"
    exit 0
  fi
  echo "Resuming $PR_URL"
}

# Waits for the PR to be green at PR_HEAD and squash merges it.
release_through_pr() {
  wait_for_pr_checks "$PR_NUMBER" "$PR_HEAD" || exit $?

  print_summary "$RELEASE_VERSION" "$PREVIOUS_TAG" "$PR_URL" "$PR_HEAD"
  confirm "Squash merge the PR?"
  merge_release_pr "$PR_NUMBER" "$PR_HEAD" "$RELEASE_VERSION" || exit $?
}

# Tags the merge commit once main is green on it, and cleans up.
tag_merge_commit() {
  local sha

  sha="$(read_merge_commit "$PR_NUMBER")" || exit 1
  wait_for_main_checks "$sha" || exit $?

  print_summary "$RELEASE_VERSION" "$PREVIOUS_TAG" "$PR_URL" "$sha"
  confirm "Tag $RELEASE_VERSION and push it? This publishes the release."
  publish_tag "$RELEASE_VERSION" "$sha" || exit 1

  delete_release_branches "$RELEASE_BRANCH" "$PR_HEAD"
  echo "Follow the tag pipeline at $PIPELINES_URL"
}

main() {
  PR_HEAD=""
  PR_URL=""
  PR_NUMBER=""
  parse_arguments "$@" || {
    local status=$?
    print_usage >&2
    exit "$status"
  }
  if [[ $HELP -eq 1 ]]; then
    print_usage
    exit 0
  fi

  CDPATH='' cd "$RELEASE_DIR/../.." || exit 1
  run_preflight || exit 1
  read_release_version || exit 1
  RELEASE_BRANCH="$(release_branch_name "$RELEASE_VERSION")"
  remember_start || exit 1

  check_already_released || exit 1
  check_untagged_release || exit 1
  check_open_pr || exit 1
  check_higher_than_tags || exit $?

  if [[ -n "$PR_NUMBER" ]]; then
    resume_release
  else
    start_release
  fi
  release_through_pr
  tag_merge_commit
}
