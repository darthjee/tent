#!/usr/bin/env bash
#
# End-to-end harness for the production tent image: proves that stray output (a
# PHP warning, an echo) never corrupts a proxied response, and that each defence
# (display_errors off in the image, OutputGuard in index.php) does so on its own.
# Where the output does get through (the guard off), it also proves that the
# dropped status and headers are logged, naming where the output started, and
# that the guarded production services log no such warning.
#
# It then fails requests on purpose (GET /__harness/fail/<trigger>): behind the
# guard, each one must be answered with the clean server error response and be
# logged without leaking; with the guard off, PHP's raw behaviour is preserved.
# After each failure, a guarded service must still answer /json like the upstream
# (Apache closes the connection after a 500, so nothing is claimed about which
# worker answers). A trigger a service does not allow must be proxied.
#
# Finally, requests which send their head and then fail
# (/__harness/fail/flush-<kind> and /__harness/fail/stream-<kind>) must be left
# as they were sent: the trigger's head, an exact body, nothing appended, no leak,
# and the guard's "headers already sent, response left as is" log line.
#
# It also completes the first-run setup on a production service which mounts no
# configuration (tent_harness_setup): unconfigured, then configured through the
# setup API, after which the submitted proxy rule works and the setup routes are
# gone.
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
# this run, which is removed on exit. See docs/agents/dev-app/end-to-end-harness.md.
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
# Unconfigured when it starts, so it takes no part in the matrix of TENT_SERVICES.
SETUP_SERVICE=tent_harness_setup

SETUP_STATUS_PATH='/api/setup/status'
SETUP_CONFIGURE_PATH='/api/setup/configure'
# One proxy rule, matching /json only: the setup paths stay unmatched, so they
# answer 404 once the setup routes are gone.
SETUP_CONFIGURATION='{"rules":[{"handler":{"type":"default_proxy","host":"http://httpbin:80","cache":false},"matchers":[{"method":"GET","uri":"/json","type":"exact"}]}]}'

REQUEST_PATHS=(
  '/json'
  '/html'
  '/robots.txt'
  '/status/404'
  '/response-headers?Set-Cookie=a%3D1&Set-Cookie=b%3D2'
)

# Each trigger of SmokeOutputMiddleware, requested as ${FAIL_PATH_PREFIX}<trigger>
# on every service whose TENT_HARNESS_FAIL (docker-compose.yml) allows it.
FAIL_PATH_PREFIX='/__harness/fail/'
FAILURE_TRIGGERS=(exception error fatal oom swallow exit)
# The triggers which send their head before failing, and the only services whose
# TENT_HARNESS_FAIL allows them.
PARTIAL_TRIGGERS=(
  flush-exception flush-error flush-fatal flush-oom flush-swallow flush-exit
  stream-exception stream-error stream-fatal stream-oom
)
PARTIAL_SERVICES="tent_harness tent_harness_log tent_harness_dev_guard"
# The head they send. The header name is in lower case, as normalise_headers
# prints it.
PARTIAL_STATUS=203
PARTIAL_HEADER='x-tent-harness-partial'
# SmokeOutputMiddleware::PARTIAL_BODY, without its trailing newline.
PARTIAL_BODY='tent harness partial body'
# Not allowed on tent_harness_off, which makes it the target of the gating check.
REFUSED_TRIGGER=fatal
# Requested after each failure, to prove that the service is still healthy.
HEALTH_PATH='/json'

# Headers that legitimately differ between the upstream and the proxy. Every
# other upstream header must reach the client with the same values, in order.
IGNORED_HEADERS='date|server|connection|keep-alive|transfer-encoding|x-powered-by'

STRAY_ECHO='tent smoke echo'
STRAY_WARNING='tent smoke warning'
GUARD_WARN_LINE='[WARN] OutputGuard discarded 16 bytes of stray output before the response was sent'
# The start of that warning, whatever the number of bytes.
GUARD_DISCARD_TEXT='OutputGuard discarded '
# The guard logs the newline as the two characters \n, and the Apache error log
# then escapes that backslash. A raw newline reaching Apache would be printed
# with a single backslash, so this only matches the guard's own escaping.
GUARD_DEBUG_LINE='[DEBUG] OutputGuard stray output excerpt: tent smoke echo\\n'
# ResponseSender's warning for headers already sent. The origin is matched by
# file name only: neither the container path nor the line number is a contract.
SENDER_WARN_TEXT='ResponseSender headers already sent (output started at '
SENDER_WARN_ORIGIN='SmokeOutputMiddleware.php:'

# SmokeOutputMiddleware::MARKER.
MARKER='tent-harness-marker-5e1f'
GUARD_ERROR_PREFIX='[ERROR] OutputGuard'
# Patterns of the whole error line: the type and the location are no contract.
GUARD_FAILED_PATTERN='\[ERROR] OutputGuard request failed: [^ ]+ in [^ ]+:[0-9]+; answered 500$'
GUARD_ENDED_PATTERN='\[ERROR] OutputGuard request ended before the response was sent; answered 500$'
# The same two lines for a failure after the head was sent.
GUARD_FAILED_SENT_PATTERN='\[ERROR] OutputGuard request failed: [^ ]+ in [^ ]+:[0-9]+; headers already sent, response left as is$'
GUARD_ENDED_SENT_PATTERN='\[ERROR] OutputGuard request ended before the response was sent; headers already sent, response left as is$'
GUARD_EARLY_CLOSE_TEXT='OutputGuard buffer was closed before the response was sent'
GUARD_MESSAGE_LINE='[DEBUG] OutputGuard failure message:'
# A request ending early leaves the stray echo and the marker, one line each.
GUARD_ENDED_BYTES=$((${#STRAY_ECHO} + 1 + ${#MARKER} + 1))
GUARD_ENDED_WARN_LINE="[WARN] OutputGuard discarded ${GUARD_ENDED_BYTES} bytes of stray output before the response was sent"
GUARD_ENDED_DEBUG_LINE="${GUARD_DEBUG_LINE}${MARKER}\\\\n"
PHP_FATAL_LINE='PHP Fatal error'

READY_TIMEOUT="${TENT_HARNESS_READY_TIMEOUT:-60}"
LOG_TIMEOUT=10
# Backstop of a failure request: a limit which does not apply fails the run fast.
FAILURE_MAX_TIME=10
CR=$'\r'

TMP="$(mktemp -d)"
SERVICE=""
REQUEST_PATH=""
REQUEST_METHOD=GET
# Prepended to the check names: the purpose of a group of shared checks.
CHECK_PREFIX=""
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

# http_request <out_prefix> <max_time> <curl_args...>
# Sends one request through harness_client, writing <out_prefix>.headers (status
# line included) and <out_prefix>.body, both byte exact. Fails when there is no
# HTTP response within <max_time> seconds; curl's and Compose's messages go to
# <out_prefix>.err.
http_request() {
  local out="$1" max_time="$2" offset
  shift 2

  rm -f "$out.raw" "$out.headers" "$out.body"
  "${COMPOSE[@]}" run --rm --no-deps -T harness_client \
    curl -sS -i --max-time "$max_time" "$@" </dev/null >"$out.raw" 2>"$out.err" || return 1

  # Byte offset of the empty line closing the header block.
  offset="$(LC_ALL=C grep -a -b -m 1 "^${CR}\$" "$out.raw" | cut -d: -f1)" || return 1

  head -c "$((offset + 2))" "$out.raw" >"$out.headers"
  tail -c "+$((offset + 3))" "$out.raw" >"$out.body"
}

# fetch <url> <out_prefix> [max_time]
# GET of <url>, with a default <max_time> of 30 seconds (see http_request).
fetch() {
  http_request "$2" "${3:-30}" "$1"
}

# post <url> <out_prefix> <json_body>
# POST of <json_body> to <url> (see http_request).
post() {
  http_request "$2" 30 -H 'Content-Type: application/json' --data-binary "$3" "$1"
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
  echo "PASS ${SERVICE}${REQUEST_PATH:+ ${REQUEST_PATH}} ${CHECK_PREFIX}$1"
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
    echo "FAIL ${SERVICE}${REQUEST_PATH:+ ${REQUEST_PATH}} ${CHECK_PREFIX}${check}"
    dev_service_note
    [[ -z "$detail" ]] || printf '%s\n' "$detail"
    if [[ -n "$REQUEST_PATH" ]]; then
      echo "--- request: ${REQUEST_METHOD} http://${SERVICE}${REQUEST_PATH}"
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

# Any HTTP response: an unconfigured service proxies nothing, so what it answers
# is left to the setup checks, which name what differs.
answers_http() {
  [[ -n "$(status_of "$1")" ]]
}

# wait_ready <service> <predicate> [hostname] [path]
# Polls <path> (default: /status/204) on <hostname> (default: <service>) until
# <predicate> accepts the response.
wait_ready() {
  local service="$1" predicate="$2" host="${3:-$1}" path="${4:-/status/204}" out="$TMP/ready" deadline
  deadline=$((SECONDS + READY_TIMEOUT))

  until fetch "http://${host}${path}" "$out" && "$predicate" "$out"; do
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

# request_service [max_time]
request_service() {
  RESPONSE="$TMP/response"
  fetch "http://${SERVICE}${REQUEST_PATH}" "$RESPONSE" "${1:-}" ||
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

# --- Failure assertions ------------------------------------------------------

# raises_php_error <trigger>: PHP records a fatal error for it. The other
# triggers only end the request early.
raises_php_error() {
  case "$1" in
    exception | error | fatal | oom) return 0 ;;
    *) return 1 ;;
  esac
}

# leak_token <trigger>: the text which gives that failure away.
leak_token() {
  case "$1" in
    error) printf '%s\n' 'Harness\DoesNotExist' ;;
    fatal) printf '%s\n' 'Maximum execution time' ;;
    oom) printf '%s\n' 'Allowed memory size' ;;
    *) printf '%s\n' "$MARKER" ;;
  esac
}

# log_token <trigger>: the leak token as searched in a log. Apache escapes the
# backslash of a class name, so its namespace is left out.
log_token() {
  local token
  token="$(leak_token "$1")"
  printf '%s\n' "${token##*\\}"
}

# family_of <trigger>: `flush` or `stream`, for a trigger of PARTIAL_TRIGGERS.
family_of() {
  printf '%s\n' "${1%%-*}"
}

# kind_of <trigger>: how a trigger of PARTIAL_TRIGGERS fails, which is a trigger
# of FAILURE_TRIGGERS: raises_php_error, leak_token and log_token take it.
kind_of() {
  printf '%s\n' "${1#*-}"
}

# expect_body_lacks <check> <text>...
expect_body_lacks() {
  local check="$1" text
  shift

  for text in "$@"; do
    ! grep -a -q -F -e "$text" "${RESPONSE}.body" ||
      fail "$check" "'${text}' found in the body"
  done

  pass "$check"
}

# expect_header <check> <normalised header line>
# The response carries that header once, with exactly that value.
expect_header() {
  local check="$1" expected="$2" actual
  actual="$(normalise_headers "$RESPONSE" | grep "^${expected%%:*}: ")" || true
  [[ "$actual" == "$expected" ]] || fail "$check" "expected '${expected}', got '${actual}'"
  pass "$check"
}

# expect_no_upstream_headers <fixture> <content_type_line>
# Nothing but the headers of the server error response: no cookie, CORS header,
# type or length of an upstream response, nor anything else left queued.
expect_no_upstream_headers() {
  local fixture="$1" content_type="$2" check="upstream headers absent" size extra

  size="$(($(wc -c <"$fixture")))"
  extra="$(normalise_headers "$RESPONSE" |
    grep -v -x -F -e "$content_type" -e 'cache-control: no-store' -e "content-length: ${size}")" || true
  [[ -z "$extra" ]] || fail "$check" "unexpected headers:"$'\n'"${extra}"

  pass "$check"
}

# The guard's answer to a failed request: the server error response, carrying
# nothing of the failure.
check_clean_failure() {
  local trigger="$1" fixture="$SERVER_ERROR_BODY" content_type

  [[ "$SERVICE" != tent_harness_dev_* ]] || fixture="$SERVER_ERROR_DEV_BODY"
  content_type="$(echo 'content-type: text/plain' | with_php_default_charset)"

  expect_status 500
  # Absences first: they name what leaked, where the fixture comparison only
  # shows that the bytes differ.
  expect_body_lacks "no marker in body" "$MARKER"
  expect_body_lacks "no leak token in body" "$(leak_token "$trigger")"
  expect_body_lacks "no PHP diagnostic in body" 'Fatal error' 'Uncaught' 'Stack trace'
  expect_body_lacks "no absolute path in body" '/var/www' '/home/app'
  expect_body "$fixture" "body is the server error fixture"
  expect_header "Content-Type: text/plain" "$content_type"
  expect_header "Cache-Control: no-store" 'cache-control: no-store'
  expect_no_upstream_headers "$fixture" "$content_type"
}

# The raw response holds one status line: no second status line or header block
# was emitted.
expect_single_head() {
  local check="single status line and header block" count

  # grep -c exits 1 when it counts nothing.
  count="$(grep -a -c '^HTTP/' "${RESPONSE}.raw")" || true
  [[ "$count" == 1 ]] || fail "$check" "expected 1 status line, got ${count}"
  pass "$check"
}

# Guard off: the negative controls. Only containment is asserted, the rest of the
# response belongs to PHP.
check_raw_failure() {
  local trigger="$1"

  expect_body_contains "$STRAY_ECHO"

  case "$SERVICE" in
    tent_harness_off)
      # display_errors off keeps the failure out of the body: PHP's log line is
      # what shows that the trigger fired, instead of the request being proxied.
      expect_new_stderr_line "$MARKER"
      ;;
    tent_harness_dev_off)
      expect_body_contains "$(leak_token "$trigger")"
      if raises_php_error "$trigger"; then
        expect_body_contains 'Fatal error'
      fi
      ;;
  esac
}

# expect_guard_error_line <pattern> <check>
# The request logged exactly one error line of the guard, matching <pattern>.
expect_guard_error_line() {
  local pattern="$1" check="$2" line

  expect_new_stderr_line "$GUARD_ERROR_PREFIX"
  line="$(grep -a -F -e "$GUARD_ERROR_PREFIX" "$TMP/stderr.after" | tail -n 1)" || true
  [[ "$line" =~ $pattern ]] || fail "$check" "got: ${line}"
  pass "$check"
}

# expect_stderr_lines_lack <check> <line_filter> <text>...
# No stderr line containing <line_filter> carries any <text>. Reads the
# stderr.after left by expect_new_stderr_line.
expect_stderr_lines_lack() {
  local check="$1" filter="$2" text
  shift 2

  # Not a pipe: under pipefail, an early match could pass for no match.
  grep -a -F -e "$filter" "$TMP/stderr.after" >"$TMP/stderr.filtered" || true
  for text in "$@"; do
    ! grep -a -q -F -e "$text" "$TMP/stderr.filtered" ||
      fail "$check" "'${text}' found in: $(grep -a -F -e "$text" "$TMP/stderr.filtered" | tail -n 1)"
  done

  pass "$check"
}

# None of the lines stderr gained since stderr.before carries the marker. Reads
# the stderr.after left by expect_new_stderr_line.
expect_no_new_stderr_marker() {
  local check="no marker on new stderr lines"

  tail -n "+$(($(wc -l <"$TMP/stderr.before") + 1))" "$TMP/stderr.after" >"$TMP/stderr.new"
  ! grep -a -q -F -e "$MARKER" "$TMP/stderr.new" ||
    fail "$check" "got: $(grep -a -F -e "$MARKER" "$TMP/stderr.new")"
  pass "$check"
}

# expect_no_new_stderr_line <check> <text>
# None of the lines stderr gained since stderr.before carries <text>. Reads the
# stderr.after left by expect_new_stderr_line.
expect_no_new_stderr_line() {
  local check="$1" text="$2"

  tail -n "+$(($(wc -l <"$TMP/stderr.before") + 1))" "$TMP/stderr.after" >"$TMP/stderr.new"
  ! grep -a -q -F -e "$text" "$TMP/stderr.new" ||
    fail "$check" "got: $(grep -a -F -e "$text" "$TMP/stderr.new")"
  pass "$check"
}

# The latest failure message of the guard must be the one of this failure.
# Reads the stderr.after left by expect_new_stderr_line.
expect_failure_message() {
  local token="$1" check="guard failure message carries '$1'" line

  line="$(grep -a -F -e "$GUARD_MESSAGE_LINE" "$TMP/stderr.after" | tail -n 1)" || true
  [[ "$line" == *"$GUARD_MESSAGE_LINE"*"$token"* ]] || fail "$check" "got: ${line}"
  pass "$check"
}

# The stderr of a failed request on the production services behind the guard.
# PHP's own lines may carry the marker: only the guard's lines are restricted.
check_failure_log() {
  local trigger="$1" token
  token="$(log_token "$trigger")"

  if raises_php_error "$trigger"; then
    expect_guard_error_line "$GUARD_FAILED_PATTERN" "guard error line names the error type and file:line"
  else
    expect_guard_error_line "$GUARD_ENDED_PATTERN" "guard error line says the request ended early"
  fi

  case "$SERVICE" in
    tent_harness)
      expect_stderr_lines_lack "no leak in guard lines" '] OutputGuard ' "$MARKER" "$token"
      if raises_php_error "$trigger"; then
        # log_errors stays on: the diagnostic is not lost.
        expect_new_stderr_line "$PHP_FATAL_LINE"
      else
        expect_no_new_stderr_marker
      fi
      ;;
    tent_harness_log)
      expect_stderr_lines_lack "no leak in guard error lines" "$GUARD_ERROR_PREFIX" "$MARKER" "$token"
      if raises_php_error "$trigger"; then
        expect_new_stderr_line "$GUARD_MESSAGE_LINE"
        expect_failure_message "$token"
      else
        expect_new_stderr_line "$GUARD_ENDED_WARN_LINE"
        expect_new_stderr_line "$GUARD_ENDED_DEBUG_LINE"
      fi
      expect_no_sender_warning
      ;;
  esac
}

# check_still_healthy <reference>
# The next request after a failure is answered like the upstream. Apache closes
# the connection after a 500, so it may be served by another worker.
check_still_healthy() {
  local reference="$1" failed_path="$REQUEST_PATH"

  REQUEST_PATH="$HEALTH_PATH"
  CHECK_PREFIX="service still healthy after ${failed_path}: "
  request_service
  check_clean_response "$reference"
  CHECK_PREFIX=""
  REQUEST_PATH="$failed_path"
}

# check_failure <trigger> <health_reference>
check_failure() {
  local trigger="$1" health_reference="$2"

  case "$SERVICE" in
    tent_harness_dev_*) ;;
    *) stderr_log "$SERVICE" >"$TMP/stderr.before" ;;
  esac
  request_service "$FAILURE_MAX_TIME"

  case " $CLEAN_SERVICES " in
    *" $SERVICE "*) check_clean_failure "$trigger" ;;
    *) check_raw_failure "$trigger" ;;
  esac

  case "$SERVICE" in
    tent_harness | tent_harness_log) check_failure_log "$trigger" ;;
  esac

  case " $CLEAN_SERVICES " in
    *" $SERVICE "*) check_still_healthy "$health_reference" ;;
  esac
}

# A request which failed after sending its head: the client receives that head and
# what was written before the failure, and nothing the guard or PHP could add.
check_partial_response() {
  local family="$1" kind="$2" content_type
  content_type="$(echo 'content-type: text/plain' | with_php_default_charset)"

  # Absences first, as in check_clean_failure: they name what leaked.
  expect_body_lacks "no marker in body" "$MARKER"
  expect_body_lacks "no leak token in body" "$(leak_token "$kind")"
  expect_body_lacks "no PHP diagnostic in body" 'Fatal error' 'Uncaught' 'Stack trace'
  expect_body_lacks "no absolute path in body" '/var/www' '/home/app'
  expect_status "$PARTIAL_STATUS"
  expect_header "Content-Type: text/plain" "$content_type"
  expect_header "X-Tent-Harness-Partial: ${family}" "${PARTIAL_HEADER}: ${family}"
  expect_single_head
  expect_body "$TMP/partial.${family}.body" "body is exactly what the trigger sent"
}

# The stderr of a request which failed after sending its head, on the production
# services behind the guard. The guard lines are restricted as in
# check_failure_log.
check_partial_failure_log() {
  local trigger="$1" family kind token
  family="$(family_of "$trigger")"
  kind="$(kind_of "$trigger")"
  token="$(log_token "$kind")"

  if raises_php_error "$kind"; then
    expect_guard_error_line "$GUARD_FAILED_SENT_PATTERN" \
      "guard error line names the error type and file:line, response left as is"
  else
    expect_guard_error_line "$GUARD_ENDED_SENT_PATTERN" \
      "guard error line says the request ended early, response left as is"
  fi

  case "$SERVICE" in
    tent_harness)
      expect_stderr_lines_lack "no leak in guard lines" '] OutputGuard ' "$MARKER" "$token"
      if raises_php_error "$kind"; then
        expect_new_stderr_line "$PHP_FATAL_LINE"
      else
        expect_no_new_stderr_marker
      fi
      ;;
    tent_harness_log)
      expect_stderr_lines_lack "no leak in guard error lines" "$GUARD_ERROR_PREFIX" "$MARKER" "$token"
      # The early-close warning comes before the discard warning, so that a
      # regression here is named by these checks.
      case "$family" in
        stream)
          # The trigger ended the guard's buffer with ob_end_flush() before the
          # failure, so the guard reports it.
          CHECK_PREFIX="early-close warning on the failure path: "
          expect_new_stderr_line "$GUARD_EARLY_CLOSE_TEXT"
          CHECK_PREFIX=""
          ;;
        flush)
          # The guard's buffer is still in place at shutdown or, for flush-oom,
          # was wiped by PHP itself: a warning would be a false positive.
          expect_no_new_stderr_line "no early-close warning while the guard's buffer is in place" \
            "$GUARD_EARLY_CLOSE_TEXT"
          ;;
      esac
      if raises_php_error "$kind"; then
        expect_new_stderr_line "$GUARD_MESSAGE_LINE"
        expect_failure_message "$token"
      fi
      case "$trigger" in
        flush-swallow | flush-exit)
          # The guard's buffer also holds the marker they printed.
          expect_new_stderr_line "$GUARD_ENDED_WARN_LINE"
          ;;
        flush-oom)
          # After an out of memory error PHP removes the output buffers itself,
          # without handing their content to the guard, which has nothing to
          # report. stream-oom does report: the guard received the stray echo
          # when the trigger ended its buffer, before the error.
          expect_no_new_stderr_line "no discard warning after an out of memory error" \
            "$GUARD_DISCARD_TEXT"
          ;;
        *)
          expect_new_stderr_line "$GUARD_WARN_LINE"
          ;;
      esac
      ;;
  esac

  # The sender never ran.
  expect_no_sender_warning
}

# check_partial_failure <trigger> <health_reference>
check_partial_failure() {
  local trigger="$1" health_reference="$2"

  case "$SERVICE" in
    tent_harness_dev_*) ;;
    *) stderr_log "$SERVICE" >"$TMP/stderr.before" ;;
  esac
  # fetch() also fails on a response which does not end cleanly.
  request_service "$FAILURE_MAX_TIME"

  check_partial_response "$(family_of "$trigger")" "$(kind_of "$trigger")"

  case "$SERVICE" in
    tent_harness | tent_harness_log) check_partial_failure_log "$trigger" ;;
  esac

  check_still_healthy "$health_reference"
}

# expect_dropped_status <code>
# The latest ResponseSender warning must report <code> as the status it dropped.
# Reads the stderr.after left by expect_new_stderr_line.
expect_dropped_status() {
  local check="ResponseSender warning reports the dropped status $1" line
  line="$(grep -a -F -e "$SENDER_WARN_TEXT" "$TMP/stderr.after" | tail -n 1)" || true
  [[ "$line" == *"$SENDER_WARN_TEXT"*"; status $1 and "* ]] || fail "$check" "got: ${line}"
  pass "$check"
}

# A trigger which a service does not allow is proxied like any other request, so
# here, and only here, the upstream's own 404 is the reference of a failure path.
# tent_harness_off has the guard off: the stray echo precedes that 404 and costs
# its status, which ResponseSender reports.
check_refused_trigger() {
  local reference="$TMP/reference.refused" expected="$TMP/body.expected"
  local check="trigger refused when not allowed"

  REQUEST_PATH="${FAIL_PATH_PREFIX}${REFUSED_TRIGGER}"
  SERVICE="$UPSTREAM_SERVICE"
  RESPONSE="$reference"
  fetch "http://httpbin${REQUEST_PATH}" "$reference" ||
    fail "upstream reference answered" "$(cat "$reference.err")"
  expect_status 404

  SERVICE=tent_harness_off
  CHECK_PREFIX="${check}: "
  stderr_log "$SERVICE" >"$TMP/stderr.before"
  request_service "$FAILURE_MAX_TIME"
  {
    printf '%s\n' "$STRAY_ECHO"
    cat "$reference.body"
  } >"$expected"
  expect_body "$expected" "body is the echo followed by the upstream body"
  expect_status 200
  expect_new_stderr_line "$SENDER_WARN_TEXT"
  expect_dropped_status 404
  CHECK_PREFIX=""
  pass "$check"
}

# --- First-run setup assertions ----------------------------------------------

# expect_json_body <json>
expect_json_body() {
  printf '%s' "$1" >"$TMP/setup.expected"
  expect_body "$TMP/setup.expected" "body is $1"
}

# post_service <json_body>
post_service() {
  RESPONSE="$TMP/response"
  REQUEST_METHOD=POST
  post "http://${SERVICE}${REQUEST_PATH}" "$RESPONSE" "$1" ||
    fail "request answered" "$(cat "$RESPONSE.err")"
}

# check_setup <json_reference>
# The first-run setup of an unconfigured production service, in order: each step
# relies on the state left by the previous one.
check_setup() {
  local reference="$1"

  SERVICE="$SETUP_SERVICE"

  CHECK_PREFIX="before setup: "
  REQUEST_PATH="$SETUP_STATUS_PATH"
  request_service
  expect_status 200
  expect_json_body '{"configured":false}'

  # Not proxied yet: what proxies it later is the submitted rule.
  REQUEST_PATH="$HEALTH_PATH"
  request_service
  expect_status 404

  CHECK_PREFIX="setup: "
  REQUEST_PATH="$SETUP_CONFIGURE_PATH"
  post_service "$SETUP_CONFIGURATION"
  expect_status 200
  expect_json_body '{"configured":true}'
  REQUEST_METHOD=GET

  CHECK_PREFIX="after setup: "
  REQUEST_PATH="$HEALTH_PATH"
  request_service
  check_clean_response "$reference"

  REQUEST_PATH="$SETUP_STATUS_PATH"
  request_service
  expect_status 404

  REQUEST_PATH="$SETUP_CONFIGURE_PATH"
  post_service "$SETUP_CONFIGURATION"
  expect_status 404
  REQUEST_METHOD=GET
  CHECK_PREFIX=""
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

# The whole body of a partial response, one per trigger family: nothing for
# flush-, SmokeOutputMiddleware::PARTIAL_BODY for stream-.
: >"$TMP/partial.flush.body"
printf '%s\n' "$PARTIAL_BODY" >"$TMP/partial.stream.body"

# shellcheck disable=SC2086 # the service list is split on purpose
"${COMPOSE[@]}" up -d "$UPSTREAM_SERVICE" $TENT_SERVICES "$SETUP_SERVICE"

# Pulls the client image, so that it does not count against a readiness timeout.
"${COMPOSE[@]}" run --rm --no-deps -T harness_client curl --version </dev/null >/dev/null

wait_ready "$UPSTREAM_SERVICE" answers_204 httpbin
wait_ready tent_harness answers_204
wait_ready tent_harness_log answers_204
wait_ready tent_harness_dev_guard answers_204
wait_ready tent_harness_off starts_with_echo
wait_ready tent_harness_dev_off contains_warning
wait_ready "$SETUP_SERVICE" answers_http "$SETUP_SERVICE" "$SETUP_STATUS_PATH"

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

health_reference="$TMP/reference.health"
SERVICE="$UPSTREAM_SERVICE"
REQUEST_PATH="$HEALTH_PATH"
RESPONSE="$health_reference"
fetch "http://httpbin${REQUEST_PATH}" "$health_reference" ||
  fail "upstream reference answered" "$(cat "$health_reference.err")"
check_reference "$health_reference"

# No upstream reference for the failure paths: the upstream could only answer a
# 404, which proves nothing. The expected answer of a guarded service is the
# fixture.
for trigger in "${FAILURE_TRIGGERS[@]}"; do
  REQUEST_PATH="${FAIL_PATH_PREFIX}${trigger}"

  for SERVICE in $TENT_SERVICES; do
    # tent_harness_off allows exception only (see docker-compose.yml).
    [[ "$SERVICE" != tent_harness_off || "$trigger" == exception ]] || continue
    check_failure "$trigger" "$health_reference"
  done
done

for trigger in "${PARTIAL_TRIGGERS[@]}"; do
  REQUEST_PATH="${FAIL_PATH_PREFIX}${trigger}"

  for SERVICE in $PARTIAL_SERVICES; do
    check_partial_failure "$trigger" "$health_reference"
  done
done

check_refused_trigger
check_setup "$health_reference"
