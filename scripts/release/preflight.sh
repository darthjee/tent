# What has to hold before anything changes.
#
# Globals used: BASH_VERSINFO
# Functions used: retry_once (ci_wait.sh)

check_tools() {
  local tool

  for tool in git gh grep sed; do
    command -v "$tool" > /dev/null 2>&1 || {
      echo "$tool is not installed" >&2
      return 1
    }
  done

  if [[ ${BASH_VERSINFO[0]} -lt 3 ]] \
    || [[ ${BASH_VERSINFO[0]} -eq 3 && ${BASH_VERSINFO[1]} -lt 2 ]]; then
    echo "bash 3.2 or newer is required" >&2
    return 1
  fi
}

# Untracked files count.
check_clean_tree() {
  local changes

  changes="$(git status --porcelain --untracked-files=all)" || {
    echo "Could not read the state of the working tree" >&2
    return 1
  }
  if [[ -n "$changes" ]]; then
    echo "The working tree is not clean:" >&2
    printf '%s\n' "$changes" >&2
    return 1
  fi
}

# Returns 1 on any failure.
run_preflight() {
  check_tools || return 1
  retry_once gh auth status > /dev/null || {
    echo "gh is not authenticated: run gh auth login" >&2
    return 1
  }
  check_clean_tree || return 1
  retry_once git fetch --prune origin || {
    echo "Could not fetch origin" >&2
    return 1
  }
}
