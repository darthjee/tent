# The confirmations and the squash merge of the release PR.
#
# Globals used: ASSUME_YES
# Functions used: query_once (ci_wait.sh), release_title (summary.sh)

# Only y or yes, in any case, confirms: anything else, including the end of
# input, exits 6. --yes skips the question.
confirm() {
  local answer=""

  [[ $ASSUME_YES -ne 1 ]] || return 0

  printf '%s [y/N] ' "$1"
  read -r answer || answer=""
  case "$answer" in
    [yY] | [yY][eE][sS]) return 0 ;;
  esac

  echo "Not confirmed" >&2
  exit 6
}

# Squash merges the PR at the head seen green. It is never retried: after a
# failure the state of the PR tells whether it was merged. Returns 5 when it was
# not, 1 when the state cannot be read.
merge_release_pr() {
  local pr="$1" sha="$2" version="$3" state

  gh pr merge "$pr" --squash --match-head-commit "$sha" \
    --subject "$(release_title "$version") (#$pr)" --body "" && return 0

  echo "gh pr merge failed; checking the state of the PR" >&2
  state="$(query_once gh pr view "$pr" --json state -q '.state')" || {
    echo "Could not read the state of the PR" >&2
    return 1
  }
  [[ "$state" != "MERGED" ]] || return 0

  echo "The PR was not merged (state: $state)" >&2
  return 5
}
