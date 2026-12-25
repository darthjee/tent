#!/usr/bin/env bash
set -euo pipefail

show_help() {
  cat <<'EOF'
Usage: scripts/build_docker_image.sh <command> <args...>

Multi-arch commands:
  push-digest  <image> <arch> <version>  Build and push untagged by digest, writing
                                         digests/<image>-<arch>. Skips (writing a
                                         .skip marker) when <version> is already
                                         multi-arch; fails when it is single-arch.
  check        <image> <arch> <version|ref>
                                         Check <arch>'s variant of the published
                                         multi-arch tag <image>:<version>, or a full
                                         ref (anything with '@' or ':', e.g.
                                         darthjee/dev_tent-base@sha256:...) as is
  check-digest <image> <arch>            Check the digest in digests/<image>-<arch>
  merge        <image> <version>         imagetools create <version> and latest from
                                         both per-arch digests. When <version> is
                                         already complete, only re-points a stale
                                         or missing latest to it.
  verify       <image> <arch> <version>  Build with --load (no push) and check it

  help                                   Show this help

Images:        tent, tent-test, dev_tent, dev_tent-base
Architectures: amd64, arm64
EOF
}

image_config() {
  local image="$1"
  EXTRA_BUILD_CONTEXT=""
  # Per-image check extras (empty unless set in the image's branch below):
  # extensions/composer for dev_tent-base; deploy tooling, Apache access and
  # error logs, PHP log level, PHP diagnostics handling and server identity
  # (no runtime versions advertised) for tent; the expected display_errors
  # setting (off in production, on in the dev and test images).
  CHECK_EXTENSIONS=""
  CHECK_COMPOSER=""
  CHECK_DEPLOY=""
  CHECK_ACCESS_LOG=""
  CHECK_ERROR_LOG=""
  CHECK_DISPLAY_ERRORS=""
  CHECK_PHP_LOG_LEVEL=""
  CHECK_PHP_DIAGNOSTICS=""
  CHECK_SERVER_IDENTITY=""

  case "$image" in
    tent)
      DOCKERFILE="dockerfiles/tent/Dockerfile"
      CONTEXT="source"
      IMAGE_NAME="darthjee/tent"
      # The Apache access-log assets live under dockerfiles/tent/, and the
      # setup wizard's sources live under frontend/, both outside the
      # "source" build context, so they are wired in as extra named build
      # contexts (space separated; see buildx_base_cmd()).
      EXTRA_BUILD_CONTEXT="tent-assets=dockerfiles/tent frontend-src=frontend"
      CHECK_DEPLOY=true
      CHECK_ACCESS_LOG=true
      CHECK_ERROR_LOG=true
      CHECK_DISPLAY_ERRORS=off
      CHECK_PHP_LOG_LEVEL=true
      CHECK_PHP_DIAGNOSTICS=true
      CHECK_SERVER_IDENTITY=true
      ;;
    tent-test)
      DOCKERFILE="dockerfiles/tent-test/Dockerfile"
      CONTEXT="source"
      IMAGE_NAME="darthjee/tent-test"
      # phpunit.xml/bootstrap.php baked into the image live under
      # dockerfiles/tent-test/, outside the "source" build context, so they
      # are wired in as an extra named build context (see buildx_base_cmd()).
      EXTRA_BUILD_CONTEXT="tent-test-assets=dockerfiles/tent-test"
      CHECK_DISPLAY_ERRORS=on
      ;;
    dev_tent)
      DOCKERFILE="dockerfiles/dev_tent/Dockerfile"
      CONTEXT="dev/api"
      IMAGE_NAME="darthjee/dev_tent"
      CHECK_DISPLAY_ERRORS=on
      ;;
    dev_tent-base)
      DOCKERFILE="dockerfiles/dev_tent-base/Dockerfile"
      CONTEXT="dev/api"
      IMAGE_NAME="darthjee/dev_tent-base"
      CHECK_EXTENSIONS="pcov"
      CHECK_COMPOSER=true
      CHECK_DISPLAY_ERRORS=on
      ;;
    *)
      echo "Invalid image: $image" >&2
      show_help >&2
      exit 1
      ;;
  esac
}

arch_config() {
  local arch="$1"
  case "$arch" in
    amd64)
      PLATFORM="linux/amd64"
      EXPECTED_MACHINE="x86_64"
      ;;
    arm64)
      PLATFORM="linux/arm64"
      EXPECTED_MACHINE="aarch64"
      ;;
    *)
      echo "Invalid arch: $arch" >&2
      show_help >&2
      exit 1
      ;;
  esac
}

# PHP runtime contract every Tent image must satisfy (GD with JPEG/PNG, exif,
# upload limits) and the expected machine for the target arch, which catches
# images accidentally built on a base of the wrong architecture.
# EXPECTED_EXTENSIONS adds per-image extensions (comma separated, e.g. pcov
# for dev_tent-base); empty for every other image.
# EXPECTED_DISPLAY_ERRORS (off or on; skipped when empty) pins the divergence
# between the images: production must hide and log PHP diagnostics, while the
# dev and test images deliberately keep showing them. The CLI reads the same
# conf.d as mod_php.
# CHECK_SERVER_IDENTITY (set for the production image only) requires expose_php
# off; nothing is asserted about expose_php on the other images.
read -r -d '' CHECK_PHP <<'PHP' || true
$failures = [];

$extensions = array_merge(
    ['gd', 'exif'],
    array_filter(array_map('trim', explode(',', getenv('EXPECTED_EXTENSIONS') ?: '')))
);
foreach ($extensions as $ext) {
    if (!extension_loaded($ext)) {
        $failures[] = "extension not loaded: $ext";
    }
}

$gd = function_exists('gd_info') ? gd_info() : [];
foreach (['JPEG Support', 'PNG Support'] as $feature) {
    if (empty($gd[$feature])) {
        $failures[] = "gd missing: $feature";
    }
}

$functions = [
    'imagecreatefromjpeg', 'imagecreatefrompng', 'imagescale', 'imagerotate',
    'imagejpeg', 'imagepng', 'exif_read_data',
];
foreach ($functions as $function) {
    if (!function_exists($function)) {
        $failures[] = "function missing: $function";
    }
}

$ini = ['upload_max_filesize' => '20M', 'post_max_size' => '25M'];
foreach ($ini as $key => $expected) {
    $actual = ini_get($key);
    if ($actual !== $expected) {
        $failures[] = "ini $key: expected $expected, got " . var_export($actual, true);
    }
}

$isOff = function ($key) {
    return in_array(strtolower((string) ini_get($key)), ['', '0', 'off'], true);
};
$displayErrors = getenv('EXPECTED_DISPLAY_ERRORS') ?: '';
$got = function ($key) {
    return var_export(ini_get($key), true);
};
if ($displayErrors === 'off') {
    if (!$isOff('display_errors')) {
        $failures[] = 'ini display_errors: expected off, got ' . $got('display_errors');
    }
    if ($isOff('log_errors')) {
        $failures[] = 'ini log_errors: expected on, got ' . $got('log_errors');
    }
} elseif ($displayErrors === 'on') {
    if ($isOff('display_errors')) {
        $failures[] = 'ini display_errors: expected on (dev default), got ' . $got('display_errors');
    }
} elseif ($displayErrors !== '') {
    $failures[] = "unknown EXPECTED_DISPLAY_ERRORS: $displayErrors";
}

if (getenv('CHECK_SERVER_IDENTITY') && !$isOff('expose_php')) {
    $failures[] = 'ini expose_php: expected off, got ' . $got('expose_php');
}

$expectedMachine = getenv('EXPECTED_MACHINE');
$machine = php_uname('m');
if ($machine !== $expectedMachine) {
    $failures[] = "machine: expected $expectedMachine, got $machine";
}

if ($failures) {
    fwrite(STDERR, "Image check FAILED:\n  - " . implode("\n  - ", $failures) . "\n");
    exit(1);
}

echo "Image check OK ($machine)\n";
PHP

# Deploy tooling contract for the tent image (darthjee/scripts 0.12.0):
# ssh/rsync/bash on PATH, deploy_frontend.sh prints the 0.12.0 usage (stderr,
# exit 1) with no action, and generate_key_file writes $HOME/ssh_key (mode
# 600) as the image's default user. Runs without set -e so every failure is
# collected and reported together.
read -r -d '' CHECK_DEPLOY_SH <<'SH' || true
failures=()

for cmd in ssh rsync bash; do
  command -v "$cmd" >/dev/null 2>&1 || failures+=("command not on PATH: $cmd")
done

# No action: 0.12.0 prints usage on stderr and exits 1 (expected, not a failure).
output="$(deploy_frontend.sh 2>&1)"
status=$?
[ "$status" -eq 1 ] || failures+=("deploy_frontend.sh without action: expected exit 1, got $status")
expected="Actions: generate_key_file build generate_folder copy_files upload link run release cleanup"
grep -qxF "$expected" <<<"$output" || failures+=("deploy_frontend.sh usage does not list: $expected")

# Smoke test as the image's default user: the key lands in a writable $HOME with mode 600.
if SSH_PRIVATE_KEY=dummy deploy_frontend.sh generate_key_file; then
  mode="$(stat -c %a "$HOME/ssh_key" 2>/dev/null)"
  [ "$mode" = "600" ] || failures+=("\$HOME/ssh_key: expected mode 600, got ${mode:-missing}")
else
  failures+=("deploy_frontend.sh generate_key_file failed (HOME=$HOME, user=$(id -un))")
fi

if [ "${#failures[@]}" -gt 0 ]; then
  printf 'Deploy check FAILED:\n' >&2
  printf '  - %s\n' "${failures[@]}" >&2
  exit 1
fi

echo "Deploy check OK ($(id -un))"
SH

# Access-log contract for the tent image: TENT_ACCESS_LOG_FORMAT selects the
# preset (safe, the default, logs neither query strings nor Referer) and a
# /etc/apache2/tent.d drop-in always wins. Starts Apache as the image's default
# user, sends one probe request and asserts on its access line according to
# $EXPECT (safe, combined or dropin). Runs without set -e so every failure is
# collected and reported together.
read -r -d '' CHECK_ACCESS_LOG_SH <<'SH' || true
failures=()
log=/tmp/out
line=""
ready=""

# In foreground mode Apache signals its whole process group on shutdown, which
# includes this script.
trap ':' TERM

apache2-foreground >>"$log" 2>&1 &
apache_pid=$!

# Poll until Apache answers (any status), giving up early if it exits.
for _ in $(seq 1 150); do
  if curl -s -o /dev/null --max-time 10 http://localhost/; then
    ready=true
    break
  fi
  kill -0 "$apache_pid" 2>/dev/null || break
  sleep 0.2
done

if [ -n "$ready" ]; then
  curl -s -o /dev/null --max-time 10 -H 'Referer: http://x/?ref=LEAK' \
    'http://localhost/probe?token=SMOKE' || failures+=("probe request failed")

  # The access line is written after the response is sent, so poll for it.
  # Lines starting with "[" belong to the error log, which shares the output.
  for _ in $(seq 1 50); do
    line="$(grep -F '/probe' "$log" | grep -v '^\[')"
    [ -n "$line" ] && break
    sleep 0.2
  done
  [ -n "$line" ] || failures+=("no access line for /probe")
else
  failures+=("Apache did not become ready (user=$(id -un))")
fi

if [ -n "$line" ]; then
  case "$EXPECT" in
    safe)
      # status, %O, %D and then the quoted user agent (no Referer in between).
      pattern='"GET /probe HTTP/1\.1" [0-9]+ [0-9]+ [0-9]+ "curl/'
      [[ "$line" =~ $pattern ]] || failures+=('expected "GET /probe HTTP/1.1" <status> <bytes> <duration> "<user agent>"')
      [[ "$line" != *SMOKE* ]] || failures+=("query string was logged (SMOKE)")
      [[ "$line" != *LEAK* ]] || failures+=("Referer was logged (LEAK)")
      ;;
    combined)
      [[ "$line" == *'?token=SMOKE'* ]] || failures+=("expected the query string: ?token=SMOKE")
      [[ "$line" == *'http://x/?ref=LEAK'* ]] || failures+=("expected the Referer: http://x/?ref=LEAK")
      ;;
    dropin)
      [[ "$line" == *'DROPIN GET /probe '* ]] || failures+=("expected the tent.d drop-in format: DROPIN GET /probe <status>")
      [[ "$line" != *SMOKE* ]] || failures+=("query string was logged (SMOKE)")
      ;;
    *)
      failures+=("unknown EXPECT: ${EXPECT:-unset}")
      ;;
  esac
fi

kill "$apache_pid" 2>/dev/null
wait "$apache_pid" 2>/dev/null

case_name="EXPECT=${EXPECT:-unset}, TENT_ACCESS_LOG_FORMAT=${TENT_ACCESS_LOG_FORMAT-<unset>}"

if [ "${#failures[@]}" -gt 0 ]; then
  printf 'Access-log check FAILED: (%s)\n' "$case_name" >&2
  printf '  - %s\n' "${failures[@]}" >&2
  printf 'Apache output:\n' >&2
  cat "$log" >&2
  exit 1
fi

echo "Access-log check OK ($case_name, $(id -un))"
SH

# Runs CHECK_ACCESS_LOG_SH in a fresh container of <ref>; the remaining
# arguments are extra "docker run" options. No --user: Apache runs as the
# image's default user (app).
run_access_log_case() {
  local ref="$1"
  shift

  docker run --rm --platform "$PLATFORM" "$@" \
    --entrypoint bash \
    "$ref" \
    -c "$CHECK_ACCESS_LOG_SH"
}

# Runs every access-log case against <ref>. The body is a subshell, so the EXIT
# trap removing the drop-in temp dir stays local to this function.
check_access_log() (
  ref="$1"
  dropin_dir="$(mktemp -d)"
  trap 'rm -rf "$dropin_dir"' EXIT

  mkdir "${dropin_dir}/tent.d"
  echo 'LogFormat "DROPIN %m %U %>s" combined' > "${dropin_dir}/tent.d/zz-test.conf"
  # Readable by the image's user (uid 1000), whatever the host umask is.
  chmod 755 "$dropin_dir" "${dropin_dir}/tent.d"
  chmod 644 "${dropin_dir}/tent.d/zz-test.conf"

  run_access_log_case "$ref" -e EXPECT=safe
  run_access_log_case "$ref" -e EXPECT=safe -e TENT_ACCESS_LOG_FORMAT=
  run_access_log_case "$ref" -e EXPECT=combined -e TENT_ACCESS_LOG_FORMAT=combined
  run_access_log_case "$ref" -e EXPECT=dropin -e TENT_ACCESS_LOG_FORMAT=combined \
    -v "${dropin_dir}/tent.d:/etc/apache2/tent.d:ro"
)

# Error-log contract for the tent image: TENT_ERROR_LOG_FORMAT selects the
# preset (safe, the default, is Apache's stock format without the
# ", referer: <value>" suffix; stock is Apache's compiled-in format) and a
# /etc/apache2/tent.d drop-in always wins. Starts Apache as the image's default
# user, sends one probe request with a Referer and asserts on the error-log
# lines (the ones starting with "[") according to $EXPECT:
#   safe     no line leaks the Referer; Tent's line keeps level, pid and client
#   stock    the request lines end with ", referer: http://x/?ref=LEAK"
#   dropin   Tent's line uses the drop-in format (DROPIN %M)
#   invalid  Apache refuses to start, listing the accepted values
#   order    no Apache run: the conf loads before the overrides conf
# With EXPECT_WARN set, a configure.php raising a warning is mounted and its
# [php:warn] line is asserted on too. For safe and stock, the request lines and
# the AH00163 startup line are printed on stdout, normalised (no timestamp,
# pid, tid or client port, no referer suffix), between markers, so the caller
# can compare both presets. Runs without set -e so every failure is collected
# and reported together.
read -r -d '' CHECK_ERROR_LOG_SH <<'SH' || true
failures=()
log=/tmp/out
conf_dir=/etc/apache2/conf-enabled
error_conf=00-tent-error-log.conf
overrides_conf=zz-tent-1-overrides.conf
tent_line=""
warn_line=""
startup_line=""
ready=""
apache_pid=""

# In foreground mode Apache signals its whole process group on shutdown, which
# includes this script.
trap ':' TERM

# Strips what legitimately differs between runs and presets: the timestamp,
# pid/tid values (keeping whether a tid is printed), the client port and the
# stock referer suffix.
normalise() {
  sed -E \
    -e 's/^\[[^]]*\]//' \
    -e 's/\[pid [0-9]+\]/[pid N]/' \
    -e 's/\[pid [0-9]+:tid [0-9]+\]/[pid N:tid N]/' \
    -e 's/\[client ([^]]*):[0-9]+\]/[client \1:PORT]/' \
    -e 's/, referer: .*$//'
}

case "${EXPECT:-}" in
  order)
    [ -f "$conf_dir/$error_conf" ] || failures+=("missing: $conf_dir/$error_conf")
    # C locale order is the order Apache includes the files in.
    order="$(LC_ALL=C ls "$conf_dir/" | grep -xF -e "$error_conf" -e "$overrides_conf" | tr '\n' ' ')"
    [ "$order" = "$error_conf $overrides_conf " ] \
      || failures+=("$conf_dir: expected $error_conf before $overrides_conf, got: ${order:-neither}")
    ;;
  safe|stock|dropin|invalid)
    apache2-foreground >>"$log" 2>&1 &
    apache_pid=$!

    # Poll until Apache answers (any status), giving up early if it exits.
    for _ in $(seq 1 150); do
      if curl -s -o /dev/null --max-time 10 http://localhost/; then
        ready=true
        break
      fi
      kill -0 "$apache_pid" 2>/dev/null || break
      sleep 0.2
    done
    ;;
  *)
    failures+=("unknown EXPECT: ${EXPECT:-unset}")
    ;;
esac

if [ "${EXPECT:-}" = invalid ]; then
  if [ -n "$ready" ]; then
    failures+=("Apache started with TENT_ERROR_LOG_FORMAT=${TENT_ERROR_LOG_FORMAT-<unset>}")
  else
    message="TENT_ERROR_LOG_FORMAT: invalid preset '${TENT_ERROR_LOG_FORMAT}' (accepted: safe, stock)"
    grep -qF "$message" "$log" || failures+=("expected the error: $message")
  fi
elif [ -n "$apache_pid" ]; then
  if [ -n "$ready" ]; then
    curl -s -o /dev/null --max-time 10 -H 'Referer: http://x/?ref=LEAK' \
      'http://localhost/probe?token=SMOKE' || failures+=("probe request failed")

    # Tent's Logger line for the probe; the drop-in format does not start
    # with "[", the others do.
    if [ "$EXPECT" = dropin ]; then
      tent_pattern='^DROPIN .*no rules matched.*uri: /probe'
    else
      tent_pattern='^\[.*no rules matched.*uri: /probe'
    fi

    for _ in $(seq 1 50); do
      tent_line="$(grep -E "$tent_pattern" "$log" | tail -n 1)"
      if [ -n "$tent_line" ] && [ -n "${EXPECT_WARN:-}" ] && [ "$EXPECT" != dropin ]; then
        # The [php:warn] line of the same request (same client address).
        client="$(printf '%s\n' "$tent_line" | grep -oE '\[client [^]]+\]')"
        warn_line="$(grep '^\[' "$log" | grep -F '[php:warn]' | grep -F "$client" | tail -n 1)"
        [ -n "$warn_line" ] && break
      elif [ -n "$tent_line" ]; then
        break
      fi
      sleep 0.2
    done
    [ -n "$tent_line" ] || failures+=("no Tent line for /probe (no rules matched)")
    if [ -n "${EXPECT_WARN:-}" ] && [ "$EXPECT" != dropin ]; then
      [ -n "$warn_line" ] || failures+=("no [php:warn] line for /probe")
    fi
    startup_line="$(grep '^\[' "$log" | grep -F 'AH00163:' | head -n 1)"
  else
    failures+=("Apache did not become ready (user=$(id -un))")
  fi

  if [ -n "$tent_line" ]; then
    suffix=', referer: http://x/?ref=LEAK'
    case "$EXPECT" in
      safe)
        ! grep '^\[' "$log" | grep -qF -e 'LEAK' -e 'x/?ref' \
          || failures+=("an error-log line contains the Referer (LEAK or x/?ref)")
        pattern='^\[[^]]+\] \[php:notice\] \[pid [0-9]+(:tid [0-9]+)?\] \[client [^]]+\] .*\[DEBUG\] \[404\] - no rules matched.* uri: /probe$'
        [[ "$tent_line" =~ $pattern ]] \
          || failures+=("Tent's line: expected [<time>] [php:notice] [pid N:tid N] [client <addr>] [DEBUG] [404] - no rules matched ... uri: /probe")
        [ -z "$startup_line" ] && failures+=("no AH00163 startup line")
        [[ "$startup_line" != *'[client '* ]] || failures+=("the AH00163 startup line has a [client ...] field")
        ;;
      stock)
        [[ "$tent_line" == *"$suffix" ]] \
          || failures+=("Tent's line: expected the stock suffix '$suffix'")
        if [ -n "$warn_line" ]; then
          [[ "$warn_line" == *"$suffix" ]] \
            || failures+=("[php:warn] line: expected the stock suffix '$suffix'")
        fi
        [ -z "$startup_line" ] && failures+=("no AH00163 startup line")
        ;;
      dropin)
        [[ "$tent_line" != *LEAK* ]] || failures+=("Tent's line contains the Referer (LEAK)")
        ;;
    esac
  fi

  kill "$apache_pid" 2>/dev/null
  wait "$apache_pid" 2>/dev/null
fi

case_name="EXPECT=${EXPECT:-unset}, TENT_ERROR_LOG_FORMAT=${TENT_ERROR_LOG_FORMAT-<unset>}, EXPECT_WARN=${EXPECT_WARN:-}"

if [ "${#failures[@]}" -gt 0 ]; then
  printf 'Error-log check FAILED: (%s)\n' "$case_name" >&2
  printf '  - %s\n' "${failures[@]}" >&2
  if [ -f "$log" ]; then
    printf 'Apache output:\n' >&2
    cat "$log" >&2
  fi
  exit 1
fi

case "$EXPECT" in
  safe|stock)
    echo "--- normalised error-log lines ---"
    printf '%s\n' "$startup_line" | normalise
    [ -n "$warn_line" ] && printf '%s\n' "$warn_line" | normalise
    printf '%s\n' "$tent_line" | normalise
    echo "--- end ---"
    ;;
esac

echo "Error-log check OK ($case_name, $(id -un))"
SH

# Runs CHECK_ERROR_LOG_SH in a fresh container of <ref>; the remaining
# arguments are extra "docker run" options. No --user: Apache runs as the
# image's default user (app).
run_error_log_case() {
  local ref="$1"
  shift

  docker run --rm --platform "$PLATFORM" "$@" \
    --entrypoint bash \
    "$ref" \
    -c "$CHECK_ERROR_LOG_SH"
}

# Prints the normalised lines found between the markers of a case's output.
error_log_lines() {
  sed -n '/^--- normalised error-log lines ---$/,/^--- end ---$/p' | sed '1d;$d'
}

# Runs every error-log case against <ref>, then compares the safe and stock
# normalised lines: apart from the referer suffix, the safe format must print
# exactly what Apache's compiled-in format does. The body is a subshell, so the
# EXIT trap removing the temp dir stays local to this function.
check_error_log() (
  ref="$1"
  tmp_dir="$(mktemp -d)"
  trap 'rm -rf "$tmp_dir"' EXIT

  mkdir "${tmp_dir}/tent.d" "${tmp_dir}/configuration"
  echo 'ErrorLogFormat "DROPIN %M"' > "${tmp_dir}/tent.d/zz-test.conf"
  cat > "${tmp_dir}/configuration/configure.php" <<'PHP'
<?php

trigger_error('tent smoke warning', E_USER_WARNING);
PHP
  # Readable by the image's user (uid 1000), whatever the host umask is.
  chmod 755 "$tmp_dir" "${tmp_dir}/tent.d" "${tmp_dir}/configuration"
  chmod 644 "${tmp_dir}/tent.d/zz-test.conf" "${tmp_dir}/configuration/configure.php"

  local configure=(-e EXPECT_WARN=true
    -v "${tmp_dir}/configuration/configure.php:/var/www/html/configuration/configure.php:ro")
  local out safe_lines empty_lines stock_lines

  out="$(run_error_log_case "$ref" -e EXPECT=safe "${configure[@]}")"
  echo "$out" | tail -n 1
  safe_lines="$(echo "$out" | error_log_lines)"

  out="$(run_error_log_case "$ref" -e EXPECT=safe -e TENT_ERROR_LOG_FORMAT= "${configure[@]}")"
  echo "$out" | tail -n 1
  empty_lines="$(echo "$out" | error_log_lines)"

  out="$(run_error_log_case "$ref" -e EXPECT=stock -e TENT_ERROR_LOG_FORMAT=stock "${configure[@]}")"
  echo "$out" | tail -n 1
  stock_lines="$(echo "$out" | error_log_lines)"

  local differential_ok=true
  if [[ -z "$safe_lines" || "$safe_lines" != "$stock_lines" ]]; then
    echo "Error-log check FAILED: safe and stock lines differ (beyond the referer suffix)" >&2
    diff <(echo "$safe_lines") <(echo "$stock_lines") | sed 's/^/  /' >&2
    differential_ok=""
  fi
  if [[ "$empty_lines" != "$safe_lines" ]]; then
    echo "Error-log check FAILED: TENT_ERROR_LOG_FORMAT= and safe lines differ" >&2
    diff <(echo "$safe_lines") <(echo "$empty_lines") | sed 's/^/  /' >&2
    differential_ok=""
  fi
  [[ -n "$differential_ok" ]] || return 1
  echo "Error-log check OK (safe matches stock without the referer suffix)"

  run_error_log_case "$ref" -e EXPECT=dropin \
    -v "${tmp_dir}/tent.d:/etc/apache2/tent.d:ro" \
    -v "${tmp_dir}/configuration/configure.php:/var/www/html/configuration/configure.php:ro"
  run_error_log_case "$ref" -e EXPECT=invalid -e TENT_ERROR_LOG_FORMAT=bogus
  run_error_log_case "$ref" -e EXPECT=order
)

# PHP log-level contract for the tent image: the conf raising mod_php to info
# is enabled and loads before the overrides conf (which includes tent.d, so a
# drop-in there can still override the level), and the production ini is
# world-readable. Runs without set -e so every failure is collected and
# reported together.
read -r -d '' CHECK_PHP_LOG_LEVEL_SH <<'SH' || true
failures=()
conf_dir=/etc/apache2/conf-enabled
level_conf=00-tent-0-php-log-level.conf
overrides_conf=zz-tent-1-overrides.conf
ini=/usr/local/etc/php/conf.d/tent.ini

if [ -f "$conf_dir/$level_conf" ]; then
  grep -qxF 'LogLevel warn php:info' "$conf_dir/$level_conf" \
    || failures+=("$conf_dir/$level_conf does not contain: LogLevel warn php:info")
else
  failures+=("missing: $conf_dir/$level_conf")
fi

# C locale order is the order Apache includes the files in.
order="$(LC_ALL=C ls "$conf_dir/" | grep -xF -e "$level_conf" -e "$overrides_conf" | tr '\n' ' ')"
[ "$order" = "$level_conf $overrides_conf " ] \
  || failures+=("$conf_dir: expected $level_conf before $overrides_conf, got: ${order:-neither}")

mode="$(stat -c %a "$ini" 2>/dev/null)"
[ "$mode" = "644" ] || failures+=("$ini: expected mode 644, got ${mode:-missing}")

if [ "${#failures[@]}" -gt 0 ]; then
  printf 'PHP log-level check FAILED:\n' >&2
  printf '  - %s\n' "${failures[@]}" >&2
  exit 1
fi

echo "PHP log-level check OK"
SH

# PHP diagnostics contract for the tent image: a warning or deprecation raised
# during a request leaves the response untouched and is written to the Apache
# error log. Starts Apache as the image's default user and requests /probe:
#   PROBE_MODE=baseline     nothing mounted; prints only the response's
#                           "<status> <content type>"
#   PROBE_MODE=diagnostics  a configure.php raising both diagnostics mounted;
#                           expects $EXPECTED_HEAD (the baseline), a clean body
#                           and both log lines
# Runs without set -e so every failure is collected and reported together.
read -r -d '' CHECK_PHP_DIAGNOSTICS_SH <<'SH' || true
failures=()
log=/tmp/out
body=/tmp/body
head=""
ready=""

# In foreground mode Apache signals its whole process group on shutdown, which
# includes this script.
trap ':' TERM

apache2-foreground >>"$log" 2>&1 &
apache_pid=$!

# Poll until Apache answers (any status), giving up early if it exits.
for _ in $(seq 1 150); do
  if curl -s -o /dev/null --max-time 10 http://localhost/; then
    ready=true
    break
  fi
  kill -0 "$apache_pid" 2>/dev/null || break
  sleep 0.2
done

if [ -n "$ready" ]; then
  head="$(curl -s -o "$body" --max-time 10 -w '%{http_code} %{content_type}' http://localhost/probe)" \
    || failures+=("probe request failed")
else
  failures+=("Apache did not become ready (user=$(id -un))")
fi

case "${PROBE_MODE:-}" in
  baseline) ;;
  diagnostics)
    if [ -n "$ready" ]; then
      [ "$head" = "$EXPECTED_HEAD" ] \
        || failures+=("status and Content-Type: expected '$EXPECTED_HEAD', got '$head'")

      for text in 'tent smoke' 'Warning:' 'Deprecated:'; do
        ! grep -qF "$text" "$body" || failures+=("response body contains: $text")
      done

      warning='\[php:warn\].*tent smoke warning'
      deprecation='\[php:info\].*tent smoke deprecated'
      for _ in $(seq 1 50); do
        grep -q "$warning" "$log" && grep -q "$deprecation" "$log" && break
        sleep 0.2
      done
      grep -q "$warning" "$log" || failures+=("no [php:warn] log line with: tent smoke warning")
      grep -q "$deprecation" "$log" || failures+=("no [php:info] log line with: tent smoke deprecated")
    fi
    ;;
  *)
    failures+=("unknown PROBE_MODE: ${PROBE_MODE:-unset}")
    ;;
esac

kill "$apache_pid" 2>/dev/null
wait "$apache_pid" 2>/dev/null

if [ "${#failures[@]}" -gt 0 ]; then
  printf 'PHP diagnostics check FAILED: (PROBE_MODE=%s)\n' "${PROBE_MODE:-unset}" >&2
  printf '  - %s\n' "${failures[@]}" >&2
  if [ -f "$body" ]; then
    printf 'Response body:\n' >&2
    cat "$body" >&2
    printf '\n' >&2
  fi
  printf 'Apache output:\n' >&2
  cat "$log" >&2
  exit 1
fi

if [ "$PROBE_MODE" = "baseline" ]; then
  echo "$head"
else
  echo "PHP diagnostics check OK ($head, $(id -un))"
fi
SH

# Runs CHECK_PHP_DIAGNOSTICS_SH in a fresh container of <ref>; the remaining
# arguments are extra "docker run" options. No --user: Apache runs as the
# image's default user (app).
run_php_diagnostics_case() {
  local ref="$1"
  shift

  docker run --rm --platform "$PLATFORM" "$@" \
    --entrypoint bash \
    "$ref" \
    -c "$CHECK_PHP_DIAGNOSTICS_SH"
}

# Requests /probe on <ref> without any configuration (the baseline), then with a
# configure.php that raises a warning and a deprecation and defines no rules.
# The body is a subshell, so the EXIT trap removing the temp dir stays local to
# this function.
check_php_diagnostics() (
  ref="$1"
  config_dir="$(mktemp -d)"
  trap 'rm -rf "$config_dir"' EXIT

  cat > "${config_dir}/configure.php" <<'PHP'
<?php

trigger_error('tent smoke warning', E_USER_WARNING);
trigger_error('tent smoke deprecated', E_USER_DEPRECATED);
PHP
  # Readable by the image's user (uid 1000), whatever the host umask is.
  chmod 755 "$config_dir"
  chmod 644 "${config_dir}/configure.php"

  baseline="$(run_php_diagnostics_case "$ref" -e PROBE_MODE=baseline)"
  run_php_diagnostics_case "$ref" -e PROBE_MODE=diagnostics -e "EXPECTED_HEAD=${baseline}" \
    -v "${config_dir}/configure.php:/var/www/html/configuration/configure.php:ro"
)

# Server identity contract for the tent image: neither PHP nor Apache advertises
# its version (Server is just "Apache", no X-Powered-By, no version footer on
# Apache's error pages) and a /etc/apache2/tent.d drop-in still wins. Starts
# Apache as the image's default user, requests a 404 answered by Tent (/probe)
# and one answered by Apache itself (/%2f, an encoded slash) and asserts on
# both according to $EXPECT:
#   default   nothing mounted
#   override  a drop-in setting ServerTokens Major and ServerSignature On
# Runs without set -e so every failure is collected and reported together.
read -r -d '' CHECK_SERVER_IDENTITY_SH <<'SH' || true
failures=()
log=/tmp/out
headers=""
body=""
server=""
ready=""

# In foreground mode Apache signals its whole process group on shutdown, which
# includes this script.
trap ':' TERM

apache2-foreground >>"$log" 2>&1 &
apache_pid=$!

# Poll until Apache answers (any status), giving up early if it exits.
for _ in $(seq 1 150); do
  if curl -s -o /dev/null --max-time 10 http://localhost/; then
    ready=true
    break
  fi
  kill -0 "$apache_pid" 2>/dev/null || break
  sleep 0.2
done

# Requests <path>, leaving the response headers (CR stripped) in $headers and
# the body in $body, then asserts on the status and headers.
request() {
  rm -f /tmp/headers /tmp/body
  curl -s --max-time 10 -D /tmp/headers -o /tmp/body "http://localhost$1" \
    || failures+=("request failed: $1")
  headers="$(tr -d '\r' < /tmp/headers)"
  body="$(cat /tmp/body)"

  grep -q '^HTTP/1\.1 404 ' <<<"$headers" \
    || failures+=("$1: expected status 404, got: $(head -n 1 <<<"$headers")")
  grep -qxF "$server" <<<"$headers" \
    || failures+=("$1: expected '$server', got '$(grep -i '^server:' <<<"$headers")'")
  ! grep -qi '^x-powered-by:' <<<"$headers" \
    || failures+=("$1: response carries $(grep -i '^x-powered-by:' <<<"$headers")")
}

case "${EXPECT:-}" in
  default) server='Server: Apache' ;;
  override) server='Server: Apache/2' ;;
  *) failures+=("unknown EXPECT: ${EXPECT:-unset}") ;;
esac

if [ -z "$ready" ]; then
  failures+=("Apache did not become ready (user=$(id -un))")
elif [ -n "$server" ]; then
  request /probe

  # $body then holds the /%2f error page.
  request /%2f
  grep -qF 'was not found on this server' <<<"$body" \
    || failures+=("/%2f: body is not Apache's 404 page")

  if [ "$EXPECT" = "default" ]; then
    ! grep -qF '<address>' <<<"$body" \
      || failures+=("/%2f: error page has an <address> footer")
    ! grep -qF 'Apache/' <<<"$body" \
      || failures+=("/%2f: error page shows the Apache version")
  else
    grep -qF '<address>Apache/2 ' <<<"$body" \
      || failures+=("/%2f: expected the error page footer: <address>Apache/2 ")
  fi
fi

kill "$apache_pid" 2>/dev/null
wait "$apache_pid" 2>/dev/null

if [ "${#failures[@]}" -gt 0 ]; then
  printf 'Server identity check FAILED: (EXPECT=%s)\n' "${EXPECT:-unset}" >&2
  printf '  - %s\n' "${failures[@]}" >&2
  printf 'Apache output:\n' >&2
  cat "$log" >&2
  exit 1
fi

echo "Server identity check OK (EXPECT=$EXPECT, $(id -un))"
SH

# Runs CHECK_SERVER_IDENTITY_SH in a fresh container of <ref>; the remaining
# arguments are extra "docker run" options. No --user: Apache runs as the
# image's default user (app).
run_server_identity_case() {
  local ref="$1"
  shift

  docker run --rm --platform "$PLATFORM" "$@" \
    --entrypoint bash \
    "$ref" \
    -c "$CHECK_SERVER_IDENTITY_SH"
}

# Runs both server identity cases against <ref>. The body is a subshell, so the
# EXIT trap removing the drop-in temp dir stays local to this function.
check_server_identity() (
  ref="$1"
  dropin_dir="$(mktemp -d)"
  trap 'rm -rf "$dropin_dir"' EXIT

  mkdir "${dropin_dir}/tent.d"
  printf '%s\n' 'ServerTokens Major' 'ServerSignature On' \
    > "${dropin_dir}/tent.d/zz-test.conf"
  # Readable by the image's user (uid 1000), whatever the host umask is.
  chmod 755 "$dropin_dir" "${dropin_dir}/tent.d"
  chmod 644 "${dropin_dir}/tent.d/zz-test.conf"

  run_server_identity_case "$ref" -e EXPECT=default
  run_server_identity_case "$ref" -e EXPECT=override \
    -v "${dropin_dir}/tent.d:/etc/apache2/tent.d:ro"
)

check_image() {
  local image="$1"
  local arch="$2"
  local version_or_ref="$3"

  image_config "$image"
  arch_config "$arch"

  # A full ref containing '@' or ':' (e.g. darthjee/dev_tent-base@sha256:...,
  # or the local tag built by verify) is used as is; a plain version means the
  # published multi-arch tag, whose <arch> variant is selected by --platform.
  local ref
  if [[ "$version_or_ref" == *@* || "$version_or_ref" == *:* ]]; then
    ref="$version_or_ref"
  else
    ref="${IMAGE_NAME}:${version_or_ref}"
  fi

  echo "Checking ${ref} (${PLATFORM})"

  # --entrypoint php: tent's CMD is apache and tent-test's is phpunit.
  docker run --rm --platform "$PLATFORM" \
    -e "EXPECTED_MACHINE=${EXPECTED_MACHINE}" \
    -e "EXPECTED_EXTENSIONS=${CHECK_EXTENSIONS}" \
    -e "EXPECTED_DISPLAY_ERRORS=${CHECK_DISPLAY_ERRORS}" \
    -e "CHECK_SERVER_IDENTITY=${CHECK_SERVER_IDENTITY}" \
    --entrypoint php \
    "$ref" \
    -r "$CHECK_PHP"

  if [[ -n "$CHECK_COMPOSER" ]]; then
    docker run --rm --platform "$PLATFORM" \
      --entrypoint composer \
      "$ref" \
      --version
  fi

  # No --user: the deploy check runs as the image's default user (app);
  # --rm makes sure the dummy key never persists.
  if [[ -n "$CHECK_DEPLOY" ]]; then
    docker run --rm --platform "$PLATFORM" \
      --entrypoint bash \
      "$ref" \
      -c "$CHECK_DEPLOY_SH"
  fi

  if [[ -n "$CHECK_ACCESS_LOG" ]]; then
    check_access_log "$ref"
  fi

  if [[ -n "$CHECK_ERROR_LOG" ]]; then
    check_error_log "$ref"
  fi

  if [[ -n "$CHECK_PHP_LOG_LEVEL" ]]; then
    docker run --rm --platform "$PLATFORM" \
      --entrypoint bash \
      "$ref" \
      -c "$CHECK_PHP_LOG_LEVEL_SH"
  fi

  if [[ -n "$CHECK_PHP_DIAGNOSTICS" ]]; then
    check_php_diagnostics "$ref"
  fi

  if [[ -n "$CHECK_SERVER_IDENTITY" ]]; then
    check_server_identity "$ref"
  fi
}

# --- Multi-arch helpers ------------------------------------------------------

# Prints the publication status of <image_name>:<version>:
#   complete   - manifest list with both linux/amd64 and linux/arm64
#   incomplete - exists, but not multi-arch (e.g. a legacy per-arch tag)
#   missing    - tag not found
# Any other inspect failure (network, auth) exits 1.
tag_status() {
  local image_name="$1"
  local version="$2"
  local raw

  if ! raw="$(docker buildx imagetools inspect --raw "${image_name}:${version}" 2>&1)"; then
    if grep -qi "not found" <<<"$raw"; then
      echo "missing"
      return 0
    fi
    echo "Failed to inspect ${image_name}:${version}:" >&2
    echo "$raw" >&2
    exit 1
  fi

  # Attestation entries (unknown/unknown) are ignored by only looking for the
  # two platforms we publish.
  if jq -e '
      (.manifests // [])
      | map(select(.platform != null) | "\(.platform.os)/\(.platform.architecture)")
      | (index("linux/amd64") != null) and (index("linux/arm64") != null)
    ' >/dev/null 2>&1 <<<"$raw"; then
    echo "complete"
  else
    echo "incomplete"
  fi
}

not_multi_arch_error() {
  echo "tag $1:$2 exists but is not multi-arch; bump the version" >&2
  exit 1
}

# The default "docker" buildx driver can't push by digest, so make sure the
# current builder uses the docker-container driver.
ensure_builder() {
  local info driver
  # Read the whole output before parsing it: piping into a reader that exits
  # early can break the pipe while buildx is still writing, which makes docker
  # exit 255 and (pipefail) silently kills this script. A failed inspect leaves
  # the driver empty, so tent-builder is used and docker reports its own errors.
  info="$(docker buildx inspect 2>/dev/null || true)"
  driver="$(awk -F': *' '/^Driver:/ {print $2; exit}' <<<"$info")"

  if [[ "$driver" == "docker-container" ]]; then
    return 0
  fi

  if docker buildx inspect tent-builder >/dev/null 2>&1; then
    docker buildx use tent-builder
  else
    docker buildx create --use --name tent-builder --driver docker-container
  fi
}

# Prints the manifest (list) digest of <ref>, or an empty string when the ref
# is missing or cannot be inspected.
manifest_digest() {
  local ref="$1"
  local raw

  if ! raw="$(docker buildx imagetools inspect "$ref" --format '{{json .Manifest}}' 2>/dev/null)"; then
    echo ""
    return 0
  fi

  jq -r '.digest // empty' <<<"$raw" 2>/dev/null || echo ""
}

digest_file() {
  echo "digests/$1-$2"
}

# Sets BUILDX_CMD to the common buildx build invocation for the configured
# image/arch; callers append their output flags. EXTRA_BUILD_CONTEXT may name
# more than one extra context (space separated, e.g. "a=dir-a b=dir-b"), one
# per --build-context flag.
buildx_base_cmd() {
  BUILDX_CMD=(docker buildx build --platform "$PLATFORM" -f "$DOCKERFILE")

  if [[ -n "$EXTRA_BUILD_CONTEXT" ]]; then
    local extra_context
    for extra_context in $EXTRA_BUILD_CONTEXT; do
      BUILDX_CMD+=(--build-context "$extra_context")
    done
  fi

  BUILDX_CMD+=("$CONTEXT")
}

push_digest() {
  local image="$1"
  local arch="$2"
  local version="$3"

  image_config "$image"
  arch_config "$arch"

  local file status
  file="$(digest_file "$image" "$arch")"
  status="$(tag_status "$IMAGE_NAME" "$version")"

  case "$status" in
    complete)
      mkdir -p digests
      touch "${file}.skip"
      echo "${IMAGE_NAME}:${version} is already multi-arch; skipping ${arch} build"
      return 0
      ;;
    incomplete)
      not_multi_arch_error "$IMAGE_NAME" "$version"
      ;;
  esac

  ensure_builder

  local tmp
  tmp="$(mktemp -d)"

  buildx_base_cmd
  BUILDX_CMD+=(
    --output "type=image,name=${IMAGE_NAME},push-by-digest=true,name-canonical=true,push=true"
    --metadata-file "${tmp}/meta.json"
  )

  "${BUILDX_CMD[@]}"

  local digest
  digest="$(jq -r '."containerimage.digest" // empty' "${tmp}/meta.json")"
  rm -rf "$tmp"

  if [[ -z "$digest" ]]; then
    echo "No containerimage.digest in buildx metadata for ${IMAGE_NAME} (${arch})" >&2
    exit 1
  fi

  mkdir -p digests
  echo "$digest" > "$file"
  echo "Pushed ${IMAGE_NAME}@${digest} (${PLATFORM}) -> ${file}"
}

check_digest() {
  local image="$1"
  local arch="$2"

  image_config "$image"

  local file
  file="$(digest_file "$image" "$arch")"

  if [[ -f "${file}.skip" ]]; then
    echo "${file}.skip found; build was skipped, nothing to check"
    return 0
  fi

  if [[ ! -s "$file" ]]; then
    echo "Missing digest file: ${file}" >&2
    exit 1
  fi

  check_image "$image" "$arch" "${IMAGE_NAME}@$(cat "$file")"
}

merge_image() {
  local image="$1"
  local version="$2"

  image_config "$image"

  local status
  status="$(tag_status "$IMAGE_NAME" "$version")"

  case "$status" in
    complete)
      # A previous merge may have published <version> but failed before
      # latest; re-point latest when it does not match <version>.
      local v_digest latest_digest
      v_digest="$(manifest_digest "${IMAGE_NAME}:${version}")"
      latest_digest="$(manifest_digest "${IMAGE_NAME}:latest")"

      if [[ -n "$v_digest" && "$v_digest" == "$latest_digest" ]]; then
        echo "${IMAGE_NAME}:${version} is already multi-arch and latest is up to date; nothing to merge"
        return 0
      fi

      echo "${IMAGE_NAME}:${version} is already multi-arch; re-pointing ${IMAGE_NAME}:latest to it"
      docker buildx imagetools create \
        -t "${IMAGE_NAME}:latest" \
        "${IMAGE_NAME}:${version}"
      return 0
      ;;
    incomplete)
      not_multi_arch_error "$IMAGE_NAME" "$version"
      ;;
  esac

  local refs=() arch file
  for arch in amd64 arm64; do
    file="$(digest_file "$image" "$arch")"
    if [[ ! -s "$file" ]]; then
      echo "Missing digest file: ${file}; refusing to create a partial manifest" >&2
      exit 1
    fi
    refs+=("${IMAGE_NAME}@$(cat "$file")")
  done

  docker buildx imagetools create \
    -t "${IMAGE_NAME}:${version}" \
    -t "${IMAGE_NAME}:latest" \
    "${refs[@]}"
}

verify_image() {
  local image="$1"
  local arch="$2"
  local version="$3"

  image_config "$image"
  arch_config "$arch"

  ensure_builder

  local tag="${IMAGE_NAME}:${version}-verify-${arch}"

  buildx_base_cmd
  BUILDX_CMD+=(--load -t "$tag")

  "${BUILDX_CMD[@]}"

  check_image "$image" "$arch" "$tag"
}

COMMAND="${1:-help}"
IMAGE="${2:-}"
ARCH="${3:-}"
VERSION="${4:-}"

case "$COMMAND" in
  check)
    check_image "$IMAGE" "$ARCH" "$VERSION"
    ;;
  push-digest)
    push_digest "$IMAGE" "$ARCH" "$VERSION"
    ;;
  check-digest)
    check_digest "$IMAGE" "$ARCH"
    ;;
  merge)
    # merge <image> <version>: the version is the third argument.
    merge_image "$IMAGE" "${3:-}"
    ;;
  verify)
    verify_image "$IMAGE" "$ARCH" "$VERSION"
    ;;
  help)
    show_help
    ;;
  *)
    echo "Invalid command: $COMMAND" >&2
    show_help >&2
    exit 1
    ;;
esac
