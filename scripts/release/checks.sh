# Classification of the CI results of a commit. No gh call: it reads lines from
# standard input, one per item:
#
#   kind<TAB>state<TAB>name
#
# kind is "check:<app slug>" for a check run, whose state is its conclusion, or
# "pending" while it is not completed, or "status" for a commit status. The name
# comes last, as it may contain spaces. Names are untrusted and never evaluated.
#
# It prints the verdict on the first line:
#
#   red      an item failed; the failed names follow, one per line
#   missing  nothing failed and the required check run is not there
#   pending  something is still running; the pending names follow
#   green    the required check run succeeded and everything else passes
#
# Globals used: none
# Functions used: none

classify_checks() {
  local kind state name outcome
  local failed="" pending="" required=0

  while IFS=$'\t' read -r kind state name || [[ -n "$kind" ]]; do
    if [[ -z "$kind" || -z "$state" || -z "$name" ]]; then
      failed="${failed}malformed line: ${kind} ${state} ${name}"$'\n'
      continue
    fi

    case "$kind" in
      check:?*)
        case "$state" in
          success | neutral | skipped) outcome=passed ;;
          pending) outcome=pending ;;
          *) outcome=failed ;;
        esac
        ;;
      status)
        case "$state" in
          success) outcome=passed ;;
          pending) outcome=pending ;;
          *) outcome=failed ;;
        esac
        ;;
      *)
        failed="${failed}${name}"$'\n'
        continue
        ;;
    esac

    [[ "$name" == Codacy* ]] && continue

    if [[ "$kind" == "check:circleci-checks" && "$name" == "test-and-release" ]]; then
      required=1
      # Finished without success: it cannot become green.
      [[ "$state" == "neutral" || "$state" == "skipped" ]] && outcome=failed
    fi

    case "$outcome" in
      failed) failed="${failed}${name}"$'\n' ;;
      pending) pending="${pending}${name}"$'\n' ;;
    esac
  done

  if [[ -n "$failed" ]]; then
    printf 'red\n%s' "$failed"
  elif [[ $required -eq 0 ]]; then
    printf 'missing\n'
  elif [[ -n "$pending" ]]; then
    printf 'pending\n%s' "$pending"
  else
    printf 'green\n'
  fi
}
