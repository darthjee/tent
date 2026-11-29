#!/usr/bin/env bash
#
# End-to-end harness for the production tent image: proves that stray output (a
# PHP warning, an echo) never corrupts a proxied response, and that each defence
# (display_errors off in the image, OutputGuard in index.php) does so on its own.
# Where the output does get through (the guard off), it also proves that the
# dropped status and headers are logged, naming where the output started, and
# that the guarded production services log no such warning.
#
# Before any service starts, it also proves that the image under test ships no
# harness code, and reads the body of the server error response from it (and from
# the working tree, for the dev services).
#
# Usage: make harness ARCH=<host arch>   (build the verify tag, then run)
#        make ci-harness ARCH=<arch>     (run against an existing verify tag)
#
# Environment:
#   TENT_HARNESS_VERSION        version of the verify tag under test (required)
#   TENT_HARNESS_ARCH           arch of the verify tag under test (required)
#   TENT_HARNESS_READY_TIMEOUT  seconds per readiness poll (default: 60)
#
# The only host dependency is docker (with Compose v2). Every request is sent by
# the harness_client service, over the network of a Compose project owned by
# this run, which is removed on exit. See docs/agents/dev-app.md.
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."

if [[ -z "${TENT_HARNESS_VERSION:-}" || -z "${TENT_HARNESS_ARCH:-}" ]]; then
  echo "TENT_HARNESS_VERSION and TENT_HARNESS_ARCH must be set:" \
    "run \`make harness\` or \`make ci-harness\`." >&2
  exit 1
fi
export TENT_HARNESS_VERSION TENT_HARNESS_ARCH

IMAGE="darthjee/tent:${TENT_HARNESS_VERSION}-verify-${TENT_HARNESS_ARCH}"

# The harness only tests the image that is already there: it never pulls or
# builds another one.
if ! docker image inspect "$IMAGE" >/dev/null 2>&1; then
  echo "Image ${IMAGE} not found locally: run \`make ci-verify-tent\` first" \
    "(same VERSION and ARCH), or \`make harness\`." >&2
  exit 1
fi

COMPOSE=(docker compose -p "tent-harness-$$" --profile harness)

UPSTREAM_SERVICE=harness_httpbin
CLEAN_SERVICES="tent_harness tent_harness_log tent_harness_dev_guard"
TENT_SERVICES="tent_harness tent_harness_log tent_harness_off tent_harness_dev_off tent_harness_dev_guard"

REQUEST_PATHS=(
  '/json'
  '/html'
  '/robots.txt'
  '/status/404'
  '/response-headers?Set-Cookie=a%3D1&Set-Cookie=b%3D2'
)

# Headers that legitimately differ between the upstream and the proxy. Every
# other upstream header must reach the client with the same values, in order.
IGNORED_HEADERS='date|server|connection|keep-alive|transfer-encoding|x-powered-by'

STRAY_ECHO='tent smoke echo'
STRAY_WARNING='tent smoke warning'
GUARD_WARN_LINE='[WARN] OutputGuard discarded 16 bytes of stray output before the response was sent'
# The guard logs the newline as the two characters \n, and the Apache error log
# then escapes that backslash. A raw newline reaching Apache would be printed
# with a single backslash, so this only matches the guard's own escaping.
GUARD_DEBUG_LINE='[DEBUG] OutputGuard stray output excerpt: tent smoke echo\\n'
# ResponseSender's warning for headers already sent. The origin is matched by
# file name only: neither the container path nor the line number is a contract.
SENDER_WARN_TEXT='ResponseSender headers already sent (output started at '
SENDER_WARN_ORIGIN='SmokeOutputMiddleware.php:'

READY_TIMEOUT="${TENT_HARNESS_READY_TIMEOUT:-60}"
LOG_TIMEOUT=10
CR=$'\r'

TMP="$(mktemp -d)"
SERVICE=""
REQUEST_PATH=""
RESPONSE=""
CHECKS=0

# Bodies of the server error response, read from the code under test at run time.
SERVER_ERROR_BODY="$TMP/server_error.body"
SERVER_ERROR_DEV_BODY="$TMP/server_error.dev.body"

# --- Lifecycle ---------------------------------------------------------------

# Prints the failure evidence (collected while the containers were still up),
# removes this run's Compose project and the temporary files.
cleanup() {
  local status=$?
  trap - EXIT
  set +e

  if [[ -f "$TMP/evidence" ]]; then
    cat "$TMP/evidence" >&2
  fi

  if ! "${COMPOSE[@]}" down -v --remove-orphans >"$TMP/down.log" 2>&1; then
    echo "Teardown failed:" >&2
    cat "$TMP/down.log" >&2
    status=1
  fi

  rm -rf "$TMP"

  if [[ "$status" -eq 0 ]]; then
    echo "Harness passed: ${CHECKS} checks against ${IMAGE}"
  else
    echo "Harness FAILED (exit ${status}) against ${IMAGE}" >&2
  fi
  exit "$status"
}

trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

# --- Containers and HTTP -----------------------------------------------------

container_id() {
  "${COMPOSE[@]}" ps -a -q "$1"
}

# docker logs, not "compose logs": the latter merges both streams, and Apache
# writes its access log to stdout.
stderr_log() {
  { docker logs "$(container_id "$1")" >/dev/null; } 2>&1
}

stdout_log() {
  docker logs "$(container_id "$1")" 2>/dev/null
}

# fetch <url> <out_prefix>
# Requests <url> through harness_client, writing <out_prefix>.headers (status
# line included) and <out_prefix>.body, both byte exact. Fails when there is no
# HTTP response; curl's and Compose's messages go to <out_prefix>.err.
fetch() {
  local url="$1" out="$2" offset

  rm -f "$out.raw" "$out.headers" "$out.body"
  "${COMPOSE[@]}" run --rm --no-deps -T harness_client \
    curl -sS -i --max-time 30 "$url" </dev/null >"$out.raw" 2>"$out.err" || return 1

  # Byte offset of the empty line closing the header block.
  offset="$(LC_ALL=C grep -a -b -m 1 "^${CR}\$" "$out.raw" | cut -d: -f1)" || return 1

  head -c "$((offset + 2))" "$out.raw" >"$out.headers"
  tail -c "+$((offset + 3))" "$out.raw" >"$out.body"
}

status_of() {
  awk 'NR == 1 { print $2 }' "$1.headers"
}

# Prints "name: value" for every compared header: lower case names, every line
# kept, ignored names dropped.
normalise_headers() {
  tail -n +2 "$1.headers" | tr -d '\r' | LC_ALL=C awk -v ignored="^(${IGNORED_HEADERS})\$" '
    {
      colon = index($0, ":")
      if (colon == 0) next
      name = tolower(substr($0, 1, colon - 1))
      value = substr($0, colon + 1)
      sub(/^[ \t]+/, "", value)
      if (name !~ ignored) print name ": " value
    }'
}

# The single known rewrite, unrelated to stray output: PHP's header() appends its
# default_charset to a text/* Content-Type that declares none. Applied to the
# upstream side only, so the proxied value is still compared exactly.
with_php_default_charset() {
  LC_ALL=C awk '
    /^content-type: text\// && index($0, "charset=") == 0 { $0 = $0 ";charset=UTF-8" }
    { print }'
}

# Groups the lines by header name, keeping the order of the values of a name.
group_by_name() {
  LC_ALL=C sort -s -t: -k1,1
}

# --- Reporting ---------------------------------------------------------------

# REQUEST_PATH is empty for the checks which send no request.
pass() {
  CHECKS=$((CHECKS + 1))
  echo "PASS ${SERVICE}${REQUEST_PATH:+ ${REQUEST_PATH}} $1"
}

dev_service_note() {
  case "$SERVICE" in
    tent_harness_dev_*)
      echo "Note: ${SERVICE} runs the checked-out source/ on dev_tent-base. It proves the" \
        "ini divergence and the guard's independence from it, not the contents of a dev image."
      ;;
  esac
}

# fail <check> [detail]
# Records the evidence of a failed check and stops; cleanup prints it.
fail() {
  local check="$1" detail="${2:-}"

  set +e
  {
    echo
    echo "FAIL ${SERVICE}${REQUEST_PATH:+ ${REQUEST_PATH}} ${check}"
    dev_service_note
    [[ -z "$detail" ]] || printf '%s\n' "$detail"
    if [[ -n "$REQUEST_PATH" ]]; then
      echo "--- request: GET http://${SERVICE}${REQUEST_PATH}"
      echo "--- received headers"
      cat "${RESPONSE}.headers"
      echo "--- received body"
      cat "${RESPONSE}.body"
      echo
      echo "--- stderr of ${SERVICE}"
      stderr_log "$SERVICE"
    fi
  } >"$TMP/evidence" 2>&1
  exit 1
}

# --- Image checks ------------------------------------------------------------

# The image under test must ship no harness code: the harness middleware is a
# crash switch. No configuration is mounted, so only what ships is inspected.
check_image_is_clean() {
  local check="no harness code" status=0 found

  found="$(docker run --rm --entrypoint sh "$IMAGE" \
    -c 'grep -rl "namespace Harness" /var/www/html' </dev/null 2>&1)" || status=$?

  # grep exits 1 when nothing matches; any other failure proves nothing.
  case "$status" in
    0) fail "$check" "the image ships harness code:"$'\n'"${found}" ;;
    1) pass "$check" ;;
    *) fail "$check" "the image could not be inspected (exit ${status}):"$'\n'"${found}" ;;
  esac
}

# read_fixture <out_file> <responder_file> <php_command...>
# Writes ServerErrorResponder::BODY, byte exact, as declared by <responder_file>
# inside the container <php_command> runs. The constant is read, never the output
# of respond(), so that a responder printing anything else differs from it.
read_fixture() {
  local out="$1" responder="$2" check="server error fixture read"
  shift 2

  "$@" -r "require '${responder}'; echo Tent\\Service\\ServerErrorResponder::BODY;" \
    </dev/null >"$out" 2>"$out.err" || fail "$check" "$(cat "$out.err" "$out")"
  [[ -s "$out" ]] || fail "$check" "${responder} gave an empty body"$'\n'"$(cat "$out.err")"
  pass "$check"
}

# --- Readiness ---------------------------------------------------------------

answers_204() {
  [[ "$(status_of "$1")" == 204 ]]
}

# display_errors off, guard off: only the echo is printed, before the headers.
starts_with_echo() {
  [[ "$(status_of "$1")" == 200 && "$(head -c "${#STRAY_ECHO}" "$1.body")" == "$STRAY_ECHO" ]]
}

# display_errors on, guard off: the warning is printed first.
contains_warning() {
  [[ "$(status_of "$1")" == 200 ]] && grep -a -q -F -e "$STRAY_WARNING" "$1.body"
}

# wait_ready <service> <predicate> [hostname]
# Polls /status/204 on <hostname> (default: <service>) until <predicate> accepts
# the response.
wait_ready() {
  local service="$1" predicate="$2" host="${3:-$1}" out="$TMP/ready" deadline
  deadline=$((SECONDS + READY_TIMEOUT))

  until fetch "http://${host}/status/204" "$out" && "$predicate" "$out"; do
    if ((SECONDS >= deadline)); then
      {
        echo
        echo "FAIL harness configuration not loaded or service not ready: ${service}" \
          "(after ${READY_TIMEOUT}s)"
        if [[ -s "$out.headers" ]]; then
          echo "It answered $(status_of "$out"), but not as its mode expects: the harness" \
            "configuration is not loaded, or a stray output defence regressed."
        else
          echo "It never answered: see its log below."
        fi
        SERVICE="$service" dev_service_note
        echo "--- last response"
        cat "$out.raw"
        echo
        echo "--- last client messages"
        cat "$out.err"
        echo "--- log of ${service}"
        docker logs "$(container_id "$service")"
      } >"$TMP/evidence" 2>&1 || true
      exit 1
    fi
    sleep 0.5
  done

  echo "READY ${service}"
}

# --- Assertions --------------------------------------------------------------

# The upstream reference must exercise what the harness claims to check.
check_reference() {
  local reference="$1" expected_status=200 cookies

  [[ "$REQUEST_PATH" != /status/404 ]] || expected_status=404
  [[ "$(status_of "$reference")" == "$expected_status" ]] ||
    fail "upstream reference status" "expected ${expected_status}, got $(status_of "$reference")"

  if [[ "$REQUEST_PATH" == /response-headers* ]]; then
    cookies="$(normalise_headers "$reference" | grep -c '^set-cookie: ')" || true
    [[ "$cookies" == 2 ]] ||
      fail "upstream reference Set-Cookie" "expected 2 Set-Cookie lines, got ${cookies}"
  fi

  pass "upstream reference fetched"
}

expect_status() {
  local expected="$1" actual
  actual="$(status_of "$RESPONSE")"
  [[ "$actual" == "$expected" ]] || fail "status ${expected}" "expected ${expected}, got ${actual}"
  pass "status ${expected}"
}

# expect_body <expected_file> <label>
expect_body() {
  local expected="$1" label="$2"

  if ! cmp -s "$expected" "${RESPONSE}.body"; then
    fail "$label" "$(
      echo "expected $(wc -c <"$expected") bytes, got $(wc -c <"${RESPONSE}.body") bytes"
      echo "first differing bytes (offset, expected, actual):"
      cmp -l "$expected" "${RESPONSE}.body" 2>&1 | head -n 10
      echo "--- diff (expected, actual)"
      diff -u "$expected" "${RESPONSE}.body" | head -n 60
    )"
  fi

  pass "$label"
}

# Every compared upstream header is present with the same ordered values.
expect_upstream_headers() {
  local reference="$1" expected="$TMP/headers.expected" actual="$TMP/headers.actual"

  normalise_headers "$reference" | with_php_default_charset | group_by_name >"$expected"
  normalise_headers "$RESPONSE" |
    LC_ALL=C awk -F: 'NR == FNR { wanted[$1] = 1; next } $1 in wanted' "$expected" - |
    group_by_name >"$actual"

  cmp -s "$expected" "$actual" ||
    fail "headers identical to upstream" "$(
      echo "--- diff (upstream, ${SERVICE})"
      diff -u "$expected" "$actual"
    )"

  pass "headers identical to upstream"
}

# expect_upstream_header_lost <reference> <name>
expect_upstream_header_lost() {
  local reference="$1" name="$2" line

  while IFS= read -r line; do
    if normalise_headers "$RESPONSE" | grep -q -x -F -e "$line"; then
      fail "upstream ${name} absent" "the response still carries: ${line}"
    fi
  done < <(normalise_headers "$reference" | grep "^${name}: ")

  if [[ "$name" == set-cookie ]] && normalise_headers "$RESPONSE" | grep -q "^${name}: "; then
    fail "upstream ${name} absent" "the response carries a ${name} header"
  fi

  pass "upstream ${name} absent"
}

# expect_body_contains <text>
expect_body_contains() {
  grep -a -q -F -e "$1" "${RESPONSE}.body" ||
    fail "body contains '$1'" "'$1' not found in the body"
  pass "body contains '$1'"
}

# count_lines <text> <file>
count_lines() {
  grep -a -c -F -e "$1" "$2" || true
}

# expect_new_stderr_line <text>
# stderr must have gained exactly one line with <text> since stderr.before was
# taken. Docker delivers logs asynchronously, hence the bounded poll.
expect_new_stderr_line() {
  local text="$1" before after deadline
  before="$(count_lines "$text" "$TMP/stderr.before")"
  deadline=$((SECONDS + LOG_TIMEOUT))

  while :; do
    stderr_log "$SERVICE" >"$TMP/stderr.after"
    after="$(count_lines "$text" "$TMP/stderr.after")"
    if ((after > before || SECONDS >= deadline)); then
      break
    fi
    sleep 0.2
  done

  ((after == before + 1)) ||
    fail "one new stderr line: ${text}" "expected $((before + 1)) lines, got ${after}"
  pass "one new stderr line: ${text}"
}

# The latest ResponseSender warning must give the middleware as the place where
# the output started. Reads the stderr.after left by expect_new_stderr_line.
expect_sender_warning_origin() {
  local check="ResponseSender warning names ${SENDER_WARN_ORIGIN}" line
  line="$(grep -a -F -e "$SENDER_WARN_TEXT" "$TMP/stderr.after" | tail -n 1)" || true
  [[ "$line" == *"$SENDER_WARN_TEXT"*"$SENDER_WARN_ORIGIN"* ]] ||
    fail "$check" "got: ${line}"
  pass "$check"
}

# No ResponseSender warning at all, readiness requests included: behind the guard
# the headers are still unsent. Reads the stderr.after left by
# expect_new_stderr_line.
expect_no_sender_warning() {
  local count
  count="$(count_lines "$SENDER_WARN_TEXT" "$TMP/stderr.after")"
  [[ "$count" == 0 ]] ||
    fail "no ResponseSender warning on stderr" "found on ${count} stderr lines"
  pass "no ResponseSender warning on stderr"
}

expect_warning_not_on_stdout() {
  local count
  stdout_log "$SERVICE" >"$TMP/stdout"
  count="$(count_lines "$STRAY_WARNING" "$TMP/stdout")"
  [[ "$count" == 0 ]] ||
    fail "warning absent from stdout" "'${STRAY_WARNING}' found on ${count} stdout lines"
  pass "warning absent from stdout"
}

request_service() {
  RESPONSE="$TMP/response"
  fetch "http://${SERVICE}${REQUEST_PATH}" "$RESPONSE" ||
    fail "request answered" "$(cat "$RESPONSE.err")"
}

# Same body, status and headers as the upstream.
check_clean_response() {
  local reference="$1"

  expect_body "$reference.body" "body identical to upstream"
  expect_status "$(status_of "$reference")"
  expect_upstream_headers "$reference"
}

# Guard off, display_errors off: the echo reaches the client and costs the
# upstream status and headers (ResponseSender's warning about it is asserted by
# check_service), while the PHP warning stays out of the body.
check_unguarded_response() {
  local reference="$1" expected="$TMP/body.expected"

  {
    printf '%s\n' "$STRAY_ECHO"
    cat "$reference.body"
  } >"$expected"

  expect_body "$expected" "body is the echo followed by the upstream body"
  expect_status 200
  expect_upstream_header_lost "$reference" content-type
  expect_upstream_header_lost "$reference" set-cookie
}

# Guard off, display_errors on: the negative control. Only containment is
# asserted, the formatting of the warnings belongs to PHP.
check_corrupted_response() {
  expect_body_contains "$STRAY_WARNING"
  expect_body_contains "$STRAY_ECHO"
  [[ "$REQUEST_PATH" != /status/404 ]] || expect_status 200
}

# check_service <reference>
check_service() {
  local reference="$1"

  # log_errors is not configured in the dev image, so its stderr is no contract.
  case "$SERVICE" in
    tent_harness_dev_*) request_service ;;
    *)
      stderr_log "$SERVICE" >"$TMP/stderr.before"
      request_service
      ;;
  esac

  case " $CLEAN_SERVICES " in
    *" $SERVICE "*) check_clean_response "$reference" ;;
  esac

  case "$SERVICE" in
    tent_harness)
      expect_new_stderr_line "$STRAY_WARNING"
      expect_warning_not_on_stdout
      [[ "$(count_lines OutputGuard "$TMP/stderr.after")" == 0 ]] ||
        fail "no OutputGuard line on stderr" "discard mode must be silent"
      pass "no OutputGuard line on stderr"
      expect_no_sender_warning
      ;;
    tent_harness_log)
      expect_new_stderr_line "$STRAY_WARNING"
      expect_warning_not_on_stdout
      expect_new_stderr_line "$GUARD_WARN_LINE"
      expect_new_stderr_line "$GUARD_DEBUG_LINE"
      expect_no_sender_warning
      ;;
    tent_harness_off)
      check_unguarded_response "$reference"
      expect_new_stderr_line "$STRAY_WARNING"
      expect_warning_not_on_stdout
      expect_new_stderr_line "$SENDER_WARN_TEXT"
      expect_sender_warning_origin
      ;;
    tent_harness_dev_off)
      check_corrupted_response
      ;;
  esac
}

# --- Run ---------------------------------------------------------------------

echo "Testing ${IMAGE}"

SERVICE=image
check_image_is_clean
read_fixture "$SERVER_ERROR_BODY" /var/www/html/lib/service/ServerErrorResponder.php \
  docker run --rm --entrypoint php "$IMAGE"

# The dev services run the working tree's source, so their expected body is read
# from it. Compose keeps their image tag in one place.
SERVICE=tent_harness_dev_guard
read_fixture "$SERVER_ERROR_DEV_BODY" /home/app/app/source/lib/service/ServerErrorResponder.php \
  "${COMPOSE[@]}" run --rm --no-deps -T --entrypoint php tent_harness_dev_guard

# shellcheck disable=SC2086 # the service list is split on purpose
"${COMPOSE[@]}" up -d "$UPSTREAM_SERVICE" $TENT_SERVICES

# Pulls the client image, so that it does not count against a readiness timeout.
"${COMPOSE[@]}" run --rm --no-deps -T harness_client curl --version </dev/null >/dev/null

wait_ready "$UPSTREAM_SERVICE" answers_204 httpbin
wait_ready tent_harness answers_204
wait_ready tent_harness_log answers_204
wait_ready tent_harness_dev_guard answers_204
wait_ready tent_harness_off starts_with_echo
wait_ready tent_harness_dev_off contains_warning

for REQUEST_PATH in "${REQUEST_PATHS[@]}"; do
  reference="$TMP/reference"
  SERVICE="$UPSTREAM_SERVICE"
  RESPONSE="$reference"
  fetch "http://httpbin${REQUEST_PATH}" "$reference" ||
    fail "upstream reference answered" "$(cat "$reference.err")"
  check_reference "$reference"

  for SERVICE in $TENT_SERVICES; do
    check_service "$reference"
  done
done
