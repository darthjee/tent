# The release branch name, the commit and PR texts and the summary shown before
# each confirmation.
#
# Globals used: REMOTE_TAGS
# Functions used: remote_tag_commit (tags.sh)

RELEASE_BRANCH_PREFIX='release/project-'

release_branch_name() {
  printf '%s%s\n' "$RELEASE_BRANCH_PREFIX" "$1"
}

# Prints the version of a release branch name. The name is untrusted: anything
# that is not exactly one returns 1.
parse_release_branch() {
  local number='(0|[1-9][0-9]*)' version

  [[ "$1" =~ ^release/project-$number\.$number\.$number$ ]] || return 1
  version="${1#"$RELEASE_BRANCH_PREFIX"}"
  printf '%s\n' "$version"
}

# The commit message, PR title and squash subject.
release_title() {
  printf 'Bump version to %s\n' "$1"
}

release_pr_body() {
  local version="$1" previous="$2"

  printf 'Version: %s\n' "$version"
  printf 'Previous tag: %s\n' "${previous:-none}"
  # shellcheck disable=SC2016
  printf '\nOpened by `scripts/release.sh`.\n'
}

# Prints the commits between the previous tag and the sha.
print_commits_since() {
  local previous="$1" sha="$2" commit commits

  commit="$(remote_tag_commit "$previous")"
  if [[ -z "$commit" ]] || ! git cat-file -e "$commit^{commit}" 2> /dev/null; then
    echo "Warning: the commit of tag $previous is not available locally; commits not listed"
    return 0
  fi

  commits="$(git log --oneline --no-decorate "$commit..$sha")" || {
    echo "Warning: could not list the commits since $previous"
    return 0
  }
  echo "Commits since $previous:"
  [[ -z "$commits" ]] || printf '%s\n' "$commits" | sed 's/^/  /'
}

print_summary() {
  local version="$1" previous="$2" url="$3" sha="$4"

  echo
  echo "Version:      $version"
  echo "Previous tag: ${previous:-none}"
  echo "PR:           $url"
  echo "SHA:          $sha"
  if [[ -z "$previous" ]]; then
    echo "There is no earlier tag; no commits to list"
  else
    print_commits_since "$previous" "$sha"
  fi
}
