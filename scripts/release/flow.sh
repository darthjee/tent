# The release, step by step.
#
# Globals used: RELEASE_DIR, HELP, VERSION_ARGUMENT
# Globals set: RELEASE_VERSION, PREVIOUS_TAG
# Functions used: parse_arguments, print_usage (args.sh), run_preflight
#   (preflight.sh), read_remote_tags, resolve_version, highest_tag,
#   version_greater (tags.sh)

# Sets RELEASE_VERSION and PREVIOUS_TAG. Returns 2 when the version is not
# higher than every tag, 1 on any other failure.
check_version() {
  read_remote_tags || return 1
  RELEASE_VERSION="$(resolve_version "$VERSION_ARGUMENT")" || return 1
  PREVIOUS_TAG="$(highest_tag)" || return 1

  if [[ -n "$PREVIOUS_TAG" ]] && ! version_greater "$RELEASE_VERSION" "$PREVIOUS_TAG"; then
    echo "Version $RELEASE_VERSION is not higher than the tag $PREVIOUS_TAG" >&2
    return 2
  fi
}

main() {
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
  check_version || exit $?
}
