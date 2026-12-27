# The release branch and the bump commit, the restore of the starting branch and
# the cleanup of the release branches.
#
# Globals used: START_BRANCH, START_COMMIT, PR_URL
# Globals set: START_BRANCH, START_COMMIT
# Functions used: retry_once (ci_wait.sh), parse_release_branch, release_title
#   (summary.sh)

BUMP_FILES=(
  README.md
  docs/guides/tent/README.md
  Makefile
  source/composer.json
)

list_remote_branch() {
  local refs

  refs="$(git ls-remote --heads origin "refs/heads/$1")" || return 1
  [[ -z "$refs" ]] || printf '%s\n' "$refs"
}

local_branch_exists() {
  git show-ref --verify --quiet "refs/heads/$1"
}

# Returns 1 when the branch exists, locally or on origin, or it cannot be told.
# Both are looked at, to print every command that deletes the leftovers.
check_no_release_branch() {
  local branch="$1" refs local_found=0

  ! local_branch_exists "$branch" || local_found=1
  refs="$(retry_once list_remote_branch "$branch")" || {
    echo "Could not list the branches of origin" >&2
    return 1
  }
  [[ $local_found -eq 1 || -n "$refs" ]] || return 0

  [[ $local_found -ne 1 ]] || echo "The branch $branch already exists locally" >&2
  [[ -z "$refs" ]] || echo "The branch $branch already exists on origin" >&2
  echo "Delete it with:" >&2
  [[ $local_found -ne 1 ]] || echo "  git branch -D $branch" >&2
  [[ -z "$refs" ]] || echo "  git push origin --delete $branch" >&2
  return 1
}

# Stays where it is when the tree is dirty, discarding nothing.
restore_start() {
  local changes

  changes="$(git status --porcelain --untracked-files=all)" || changes="unknown"
  if [[ -n "$changes" ]]; then
    echo "The working tree is not clean: staying here, nothing was discarded" >&2
    return 0
  fi

  if [[ -z "$START_BRANCH" ]]; then
    git checkout --quiet --detach "$START_COMMIT"
  elif ! local_branch_exists "$START_BRANCH" && parse_release_branch "$START_BRANCH" > /dev/null; then
    git checkout --quiet --detach origin/main
  else
    git checkout --quiet "$START_BRANCH" --
  fi || echo "Could not restore the starting branch" >&2
}

# EXIT trap: the exit status is kept.
restore_on_exit() {
  local status=$?

  set +e
  trap '' INT
  restore_start
  [[ $status -eq 0 || -z "${PR_URL:-}" ]] || echo "PR: $PR_URL" >&2
  exit "$status"
}

# Records the starting branch, or commit when detached, and restores it on every
# exit from here on.
remember_start() {
  local ref

  START_BRANCH=""
  START_COMMIT="$(git rev-parse --verify HEAD)" || {
    echo "Could not read the current commit" >&2
    return 1
  }
  if ref="$(git symbolic-ref --quiet HEAD)"; then
    START_BRANCH="${ref#refs/heads/}"
  fi

  trap restore_on_exit EXIT
  trap 'exit 130' INT
}

# Creates the release branch from origin/main and commits the bump on it.
create_release_commit() {
  local branch="$1" version="$2" title

  git checkout --quiet --no-track -b "$branch" origin/main || {
    echo "Could not create the branch $branch" >&2
    return 1
  }
  "$BASH" scripts/bump_version.sh "$version" || {
    echo "The version bump failed" >&2
    return 1
  }
  git add -- "${BUMP_FILES[@]}" || {
    echo "Could not stage the version bump" >&2
    return 1
  }
  if git diff --cached --quiet; then
    echo "Nothing to bump: $version is already on origin/main." >&2
    echo "It was bumped outside the script and must be tagged by hand." >&2
    return 1
  fi

  title="$(release_title "$version")"
  git commit --quiet -m "$title" || {
    echo "Could not commit the version bump" >&2
    return 1
  }
}

# Moves off the release branch when the run started on it: it ends detached at
# origin/main, also on exit, so that the branch can be deleted.
leave_release_branch() {
  local branch="$1" commit

  [[ "$START_BRANCH" == "$branch" ]] || return 0
  commit="$(git rev-parse --verify origin/main)" || {
    echo "Warning: could not read origin/main" >&2
    return 0
  }
  START_BRANCH=""
  START_COMMIT="$commit"
}

# Deletes the local release branch, unless it has commits that are not in the
# head of the merged PR. There may be none, when resuming from another clone.
delete_local_release_branch() {
  local branch="$1" head="$2"

  local_branch_exists "$branch" || return 0
  if ! git merge-base --is-ancestor "refs/heads/$branch" "$head"; then
    echo "Warning: the local branch $branch has commits that are not in the merged PR; it was kept" >&2
    return 0
  fi
  git branch --quiet -D "$branch" \
    || echo "Warning: could not delete the local branch $branch" >&2
}

# Leaves the release branch and deletes it, locally and on origin. The release
# is done by now, so a failure only warns.
delete_release_branches() {
  local branch="$1" head="$2"

  leave_release_branch "$branch"
  restore_start
  delete_local_release_branch "$branch" "$head"
  git push --quiet --no-follow-tags origin --delete "refs/heads/$branch" \
    || echo "Warning: could not delete the branch $branch on origin" >&2
}
