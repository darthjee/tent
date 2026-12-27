# Versions and tags. Tags are read from the remote, never from local tags.
#
# Globals used: REMOTE_TAGS
# Globals set: REMOTE_TAGS
# Functions used: retry_once (ci_wait.sh)

VERSION_PATTERN='^[0-9]+\.[0-9]+\.[0-9]+$'

# Prints the remote tag refs, or nothing when the query fails.
list_remote_tag_refs() {
  local refs

  refs="$(git ls-remote --tags origin)" || return 1
  [[ -z "$refs" ]] || printf '%s\n' "$refs"
}

# Sets REMOTE_TAGS to one "X.Y.Z commit" line per release tag. An annotated tag
# is listed with the commit it points to. Returns 1 when the query fails, which
# never means that there are no tags.
read_remote_tags() {
  local refs sha ref name peeled="" plain=""

  refs="$(retry_once list_remote_tag_refs)" || {
    echo "Could not list the tags of origin" >&2
    return 1
  }

  while read -r sha ref; do
    name="${ref#refs/tags/}"
    if [[ "$name" == *'^{}' ]]; then
      name="${name%???}"
      [[ ! "$name" =~ $VERSION_PATTERN ]] || peeled="${peeled}${name} ${sha}"$'\n'
    else
      [[ ! "$name" =~ $VERSION_PATTERN ]] || plain="${plain}${name} ${sha}"$'\n'
    fi
  done <<< "$refs"

  # The peeled lines come first, so they win in remote_tag_commit.
  REMOTE_TAGS="${peeled}${plain}"
}

# Prints the commit of a remote tag, or nothing when there is no such tag.
remote_tag_commit() {
  local version="$1" name sha

  while read -r name sha; do
    if [[ "$name" == "$version" ]]; then
      printf '%s\n' "$sha"
      return 0
    fi
  done <<< "$REMOTE_TAGS"
}

# Whether the first version is higher than the second, number by number. Base 10
# is forced, as a part such as 08 is not an octal number.
version_greater() {
  local left="$1." right="$2." index left_part right_part

  for index in 1 2 3; do
    left_part=$((10#${left%%.*}))
    right_part=$((10#${right%%.*}))
    [[ $left_part -eq $right_part ]] || {
      [[ $left_part -gt $right_part ]]
      return
    }
    left="${left#*.}"
    right="${right#*.}"
  done
  return 1
}

# Prints the highest remote tag, or nothing when there is none.
highest_tag() {
  local name sha highest=""

  while read -r name sha; do
    [[ -n "$name" ]] || continue
    if [[ -z "$highest" ]] || version_greater "$name" "$highest"; then
      highest="$name"
    fi
  done <<< "$REMOTE_TAGS"

  [[ -z "$highest" ]] || printf '%s\n' "$highest"
}

# Prints the version on origin/main, read as bump_version.sh reads it.
current_version() {
  local readme version

  readme="$(git show origin/main:README.md)" || {
    echo "Could not read README.md on origin/main" >&2
    return 1
  }
  version="$(printf '%s\n' "$readme" \
    | grep -oE '\*\*Current Version:\*\* \[[0-9]+\.[0-9]+\.[0-9]+\]' \
    | grep -oE '[0-9]+\.[0-9]+\.[0-9]+')" || version=""
  [[ "$version" =~ $VERSION_PATTERN ]] || {
    echo "Could not read the current version on origin/main" >&2
    return 1
  }

  printf '%s\n' "$version"
}

# Prints the version to release for an argument: X.Y.Z as it is, or the
# increment of the version on origin/main.
resolve_version() {
  local argument="$1" current major rest minor patch

  case "$argument" in
    major | minor | patch) ;;
    *)
      printf '%s\n' "$argument"
      return 0
      ;;
  esac

  current="$(current_version)" || return 1
  major=$((10#${current%%.*}))
  rest="${current#*.}"
  minor=$((10#${rest%%.*}))
  patch=$((10#${rest#*.}))

  case "$argument" in
    major) echo "$((major + 1)).0.0" ;;
    minor) echo "$major.$((minor + 1)).0" ;;
    patch) echo "$major.$minor.$((patch + 1))" ;;
  esac
}
