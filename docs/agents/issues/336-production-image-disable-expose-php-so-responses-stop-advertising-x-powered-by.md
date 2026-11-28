# Issue: Production image: disable expose_php so responses stop advertising X-Powered-By

## Description

Stop the production `darthjee/tent` image from advertising its software versions: no `X-Powered-By` from PHP, a bare `Server: Apache`, and no version footer on Apache error pages, while `/etc/apache2/tent.d/` drop-ins can still override the Apache settings.

### Context

Spawned from #329, which hardened the production PHP runtime by moving diagnostics to the log stream (`display_errors = Off`, `log_errors = On`) and deliberately left `expose_php` out of scope: an advertised header is not body corruption. Issue: https://github.com/darthjee/tent/issues/336

Affected module: the production Docker image only — `dockerfiles/tent/php/tent.ini`, two new drop-ins and `00-tent-access-log.conf` under `dockerfiles/tent/apache/`, the corresponding `COPY` lines in `dockerfiles/tent/Dockerfile`, the image checks in `scripts/build_docker_image.sh`, and the related docs. No change to the Tent runtime code, to `dev/`, or to the release pipeline.

Reference documentation: PHP runtime configuration, `expose_php` — https://www.php.net/manual/en/ini.core.php and the PHP security guide chapter on hiding PHP — https://www.php.net/manual/en/security.hiding.php . Apache `mod_core` directives `ServerTokens` and `ServerSignature` — https://httpd.apache.org/docs/2.4/mod/core.html

## Problem

The production image `darthjee/tent` is built `FROM php:8.4-apache`. The base image ships no active `php.ini`, so PHP runs on its compiled defaults. The only PHP settings the image adds are the four directives in `dockerfiles/tent/php/tent.ini`, copied to `/usr/local/etc/php/conf.d/tent.ini`: `display_errors`, `log_errors`, `upload_max_filesize` and `post_max_size`. `expose_php` is not among them and therefore stays `On`.

Two consequences follow from that single missing line.

First, every response served by Tent carries `X-Powered-By: PHP/8.4.x`, disclosing the exact runtime version. Tent is a cache proxy: it forwards upstream responses, serves disk cache entries and delivers static files. It should not decorate any of them with an implementation header of its own. Advertising the precise PHP patch level hands an attacker the first half of a fingerprint — which version to target, which CVEs are worth trying — for no operational benefit.

Second, the same class of leak exists one layer down, in Apache itself. The `Server` response header and the version footer on error pages are governed by `ServerTokens` and `ServerSignature`. Tent ships no value for either, so the values come from the distribution's `conf-enabled/security.conf`, which on Debian-family packaging defaults to `ServerTokens OS` and `ServerSignature On` — that is, `Server: Apache/2.4.x (Debian)` and an identifying footer on every generated error page.

Issue #329 fixed a different problem in the same file: a notice printed during a request reaches the client before `ResponseSender` emits headers, corrupting the proxied response. #329 silenced diagnostics into the log stream and explicitly left `expose_php` out of scope, because an advertised header is not body corruption. This issue closes that gap and takes the adjacent Apache identity settings with it, since fixing one without the other leaves the version advertised anyway.

### Current behaviour (reference)

| Location | Behaviour today |
| --- | --- |
| [dockerfiles/tent/Dockerfile](https://github.com/darthjee/tent/blob/main/dockerfiles/tent/Dockerfile) | `FROM php:8.4-apache`. Copies `php/tent.ini` to `/usr/local/etc/php/conf.d/tent.ini` and two `00-tent-*` files to `/etc/apache2/conf-enabled/`. No `expose_php`, no `ServerTokens`, no `ServerSignature`. |
| [dockerfiles/tent/php/tent.ini](https://github.com/darthjee/tent/blob/main/dockerfiles/tent/php/tent.ini) | Four directives only: `display_errors = Off`, `log_errors = On`, `upload_max_filesize = 20M`, `post_max_size = 25M`. `expose_php` absent, so PHP's default `On` applies. |
| [dockerfiles/tent/apache/00-tent-0-php-log-level.conf](https://github.com/darthjee/tent/blob/main/dockerfiles/tent/apache/00-tent-0-php-log-level.conf) | Single directive: `LogLevel warn php:info`. |
| [dockerfiles/tent/apache/00-tent-access-log.conf](https://github.com/darthjee/tent/blob/main/dockerfiles/tent/apache/00-tent-access-log.conf) | Defines the access-log presets, then includes `/etc/apache2/tent.d/*.conf`, which therefore loads before the distribution's `security.conf`. |
| [scripts/build_docker_image.sh](https://github.com/darthjee/tent/blob/main/scripts/build_docker_image.sh) | `CHECK_PHP` runs inside the built image via `docker run --entrypoint php ... -r "$CHECK_PHP"`. It asserts gd/exif availability, a list of functions, and the upload and diagnostics ini values through `ini_get`. No assertion on `expose_php`, and no check on the identity headers. `verify_image` builds with `--load -t <tag>` and then calls `check_image` on that tag. |
| [Makefile](https://github.com/darthjee/tent/blob/main/Makefile) | `ci-verify-tent` delegates to `./scripts/build_docker_image.sh verify tent $(ARCH) $(VERSION)`. |
| [.circleci/config.yml](https://github.com/darthjee/tent/blob/main/.circleci/config.yml) | The `verify` job runs `make ci-verify-<target> ARCH=<arch>` on `machine`, for targets `base`, `tent` and `tent-test`, on both `amd64` and `arm64`. `verify-tent-*` requires all unit/lint/dev checks first. |
| [source/source/lib/service/ResponseSender.php](https://github.com/darthjee/tent/blob/main/source/source/lib/service/ResponseSender.php) | Emits the status code, then each `Response` header line through an injectable emitter with `replace = false`, then echoes the body. It adds no header of its own and removes none. |
| [dockerfiles/tent-test/Dockerfile](https://github.com/darthjee/tent/blob/main/dockerfiles/tent-test/Dockerfile) | `FROM darthjee/dev_tent-base:0.1.0` — the test image does not inherit from `darthjee/tent`, so a change to the production ini does not reach it. |

## Expected Behavior

- A response generated by Tent itself (for example the 404 produced when no rule matches) carries no `X-Powered-By` header.
- Such a response carries `Server: Apache`, with no version, no minor and no operating-system token.
- Error pages generated by Tent's Apache carry no `Apache/2.4.x` version footer.
- A static file response carries no `X-Powered-By` header.
- `php -i` inside the `darthjee/tent` image reports `expose_php => Off`.
- The CI `verify` job for the `tent` target fails if any of the above regresses, on both `amd64` and `arm64`.
- The image still starts, still proxies, still serves cache and static files, still logs diagnostics to the log stream, and still answers with the upstream headers untouched (apart from `Server`, which Apache already replaces today).

### Scope

| In scope | Out of scope |
| --- | --- |
| `X-Powered-By` added by Tent's PHP, on every response including static files | `X-Powered-By` and other headers sent by upstream backends |
| Apache's `Server` header and error page footer | Removing the `Server: Apache` header altogether, which `ServerTokens` cannot do |
| Moving the `tent.d` include so consumer overrides load last | The Apache version and `(Debian)` in the error log startup line |
| Image checks for `tent`, and the related docs | The `dev_tent`, `dev_tent-base` and `tent-test` images |
| | Tent's PHP code and the end-to-end harness |

### Edge cases (pinned)

- Upstream sends its own `X-Powered-By`: it is still forwarded, verbatim. Today the client receives both Tent's line and the upstream one; afterwards only the upstream one.
- Upstream sends its own `Server` header: Apache replaces it, so the client receives a single `Server` line carrying Apache's value (`Apache` after this change). Pre-existing behaviour.
- Static file responses: every request goes through `index.php`, so a file served by `StaticFileHandler` carries `X-Powered-By` today and must stop carrying it.
- Errors Apache raises itself, before PHP runs (for example `400` on a malformed request or an oversized header): today they carry the versioned `Server` header and footer; both are covered by the Apache directives.
- Apache's startup line in the error log (`AH00163: ... configured`) stops listing `PHP/8.4.x`. It still lists the Apache version and `(Debian)`.
- A user mounts an ini file of their own into `/usr/local/etc/php/conf.d/`: `conf.d` files load in alphabetical order and a later file overrides `tent.ini`. A `zz-*.ini` file with `expose_php = On` restores the header. Intended.
- A user mounts a file over `tent.ini`, which the reference docs already advise against: `expose_php` returns to `On` unless their file sets it. Same exposure as today for the other four directives; documented, not defended against.
- A user overrides `ServerTokens` or `ServerSignature` through a `*.conf` file in `/etc/apache2/tent.d/`: their value wins. Intended.
- `verify-tent-test` and `verify-base` keep passing untouched: neither image inherits the production ini or the new Apache drop-ins.

### Backward compatibility

Proxying, caching, static files and response bodies do not change, and cache entries need no migration. The change applies by default, with no opt-in flag or environment variable: hardening only helps if it is on by default, and each setting can be restored with an override file.

| Who is affected | What changes | How to get the previous behaviour |
| --- | --- | --- |
| Monitoring, tests or scripts that read `Server` or `X-Powered-By` | `Server` becomes `Apache`, and Tent's `X-Powered-By` disappears | `ServerTokens OS` in `tent.d`; `expose_php = On` in a `zz-*.ini` file |
| Anything matching Apache's error page footer | The footer disappears | `ServerSignature On` in `tent.d` |
| Anyone reading the PHP version from the error log startup line | It is no longer listed | `expose_php = On` in a `zz-*.ini` file |
| `tent.d` files with settings that a later distribution file currently overrides | Those settings start applying | Remove the line |
| A custom `conf-enabled` file setting `ServerTokens` or `ServerSignature`, named to sort between `security.conf` and `zz-tent-0-server-identity.conf` | Tent's value now wins | Move the setting to `tent.d` |
| Images built `FROM darthjee/tent` | They inherit all of the above | The same overrides |

## Solution

One directive in the existing PHP ini, two new Apache drop-ins, and the `tent.d` include moved so consumer overrides load last:

```ini
; dockerfiles/tent/php/tent.ini
; Production PHP settings for the tent image.
;
; expose_php = Off suppresses the X-Powered-By header mod_php appends to every
; response. The proxy must not advertise its own runtime version to clients; a
; fingerprintable version is all the header provides.
expose_php = Off
```

```apache
# dockerfiles/tent/apache/zz-tent-0-server-identity.conf
# Apache identity is not Tent's to advertise either: ServerTokens Prod reduces
# the Server header to "Apache", ServerSignature Off removes the version footer
# from error pages and directory listings. ServerTokens is valid in server
# config context only, which is what conf-enabled is. Must sort after the
# distribution's security.conf, which sets the defaults.
ServerTokens Prod
ServerSignature Off
```

```apache
# dockerfiles/tent/apache/zz-tent-1-overrides.conf
# Consumer overrides: always win, because this file sorts last in conf-enabled.
IncludeOptional /etc/apache2/tent.d/*.conf
```

The `IncludeOptional /etc/apache2/tent.d/*.conf` line (and its comment) is removed from `dockerfiles/tent/apache/00-tent-access-log.conf`, and the Dockerfile gains two `COPY` lines, mirroring the existing drops in the same build context:

```dockerfile
COPY --from=tent-assets apache/zz-tent-0-server-identity.conf /etc/apache2/conf-enabled/zz-tent-0-server-identity.conf
COPY --from=tent-assets apache/zz-tent-1-overrides.conf /etc/apache2/conf-enabled/zz-tent-1-overrides.conf
```

### Semantics

1. `expose_php = Off` is applied through the same ini file #329 introduced, so the production image keeps a single PHP settings surface instead of a second `conf.d` fragment.
2. `expose_php = Off` removes the `X-Powered-By` header that mod_php appends. It does not affect the response body, the status code, logging, or any header coming from the upstream backend.
3. `ServerTokens Prod` reduces Apache's `Server` header to `Apache`, dropping version, minor, OS and compiled-in module information.
4. `ServerSignature Off` removes the version footer Apache renders on its own generated error pages and directory listings.
5. Both Apache directives are global server configuration; they are not per virtual host and must not be expressed as a `<VirtualHost>` block.
6. The identity drop-in must load after the distribution's `conf-enabled/security.conf`, which is where the default `ServerTokens OS` / `ServerSignature On` values come from. `conf-enabled/*.conf` is included in alphabetical order, so the file names carry the ordering requirement: `security.conf`, then `zz-tent-0-server-identity.conf`, then `zz-tent-1-overrides.conf`.
7. The Apache identity drop-in is a separate file from `00-tent-0-php-log-level.conf`, since the two solve unrelated problems.
8. Nothing changes in the PHP code path: `ResponseSender` keeps emitting every header line it receives from the `Response` object.

### Consumer overrides

`/etc/apache2/tent.d/` is the one Apache override location users are told about, and it is documented as always winning. Today it is included from `00-tent-access-log.conf`, which loads before the distribution's `security.conf`, so a `ServerTokens` or `ServerSignature` set there would be silently ignored. Moving the include into `zz-tent-1-overrides.conf` makes a `tent.d` drop-in win over both the distribution defaults and Tent's identity settings. A user who wants the previous values back mounts a `*.conf` file in `tent.d` containing:

```apache
ServerTokens OS
ServerSignature On
```

Alternatives considered:

- **Strip the two directives from `security.conf` with `sed`** and ship Tent's in a `00-tent-0-*` file. Rejected: it edits a base image file, silently does nothing if that file changes, and leaves the other `security.conf` settings beating `tent.d`.
- **Keep the include where it is** and document a second override location (a `conf-enabled` file sorting after Tent's). Rejected: two override locations with different rules, contradicting the documented one.

Side effect, accepted: a line already present in a user's `tent.d` file that is ignored today because a later distribution file overrides it (for example `TraceEnable`) starts applying.

### Header provenance: three distinct sources

The `X-Powered-By` seen on a real response can come from three different places, and only one of them is in scope here.

- `X-Powered-By` appended by mod_php in the Tent container. Removed by this issue.
- `Server` / error-page footer produced by the Apache instance inside the Tent container. Removed by this issue.
- Any header, including a `X-Powered-By`, produced by a proxied upstream backend. Re-emitted verbatim by `ResponseSender`, which is correct proxy behaviour: the proxy is transparent about what the backend declares. The exception is `Server`, which Apache always replaces with its own value.

Scope of this issue is the first two. The third is explicitly out of scope and gets its own decision only if the project ever wants an opt-in response-header filter.

### Design decisions

| Decision | Choice | Rationale |
| --- | --- | --- |
| Scope of the X-Powered-By fix | Only the header emitted by Tent's own PHP | The header from an upstream backend is the backend's declaration; stripping it is a response-filtering feature, not a hardening default |
| Apache identity | `ServerTokens Prod` and `ServerSignature Off` in the same change | Fixing `expose_php` alone still leaves `Server: Apache/2.4.x (Debian)`, so the version stays advertised |
| Where `expose_php` lives | Existing `dockerfiles/tent/php/tent.ini` | Keeps one production PHP settings file, avoids a second fragment in `conf.d` that could silently override the first |
| Where the Apache directives live | New `conf-enabled` drop-in whose name sorts after `security.conf` | `ServerTokens` is server-scope and the distribution's `security.conf` sets the default; alphabetical inclusion order decides the winner |
| Consumer overrides | Move the `tent.d` include into `zz-tent-1-overrides.conf`, loaded last | Keeps `tent.d` as the single override location that always wins, without editing base image files |
| Which images | Only `darthjee/tent` (production) | The test and dev images run under other conditions; `tent-test` does not even inherit from `tent` |
| Check shape | `ini_get` assertion in `CHECK_PHP` plus an HTTP check | `ini_get` proves the setting; only a real request proves the header is gone |
| Check gating | One `CHECK_SERVER_IDENTITY` flag, set for `tent` only | The dev and test images keep `expose_php` on; this issue promises nothing about them, so their value is not asserted either way |
| End-to-end harness | Unchanged | Its header comparison also runs on dev services with `expose_php` on, so it must keep ignoring `X-Powered-By`; the build script already checks both architectures |

### Implementation notes

- Add `expose_php = Off` to `dockerfiles/tent/php/tent.ini`, with a comment explaining why (the file already documents its reasoning per directive).
- Add `dockerfiles/tent/apache/zz-tent-0-server-identity.conf` with `ServerTokens Prod` and `ServerSignature Off`.
- Add `dockerfiles/tent/apache/zz-tent-1-overrides.conf` with the `IncludeOptional /etc/apache2/tent.d/*.conf` line, and remove that line from `00-tent-access-log.conf`.
- Add the matching `COPY --from=tent-assets ...` lines to the `COPY` block of `dockerfiles/tent/Dockerfile`, next to the two existing `conf-enabled` drops, before the `RUN ... apache2ctl -t` step so a syntax error fails the build.
- Update the load-order comments that say `00-tent-access-log.conf` includes `tent.d`: in `dockerfiles/tent/Dockerfile` and above `CHECK_PHP_LOG_LEVEL_SH` in `scripts/build_docker_image.sh`. The order assertion in that check becomes: `00-tent-0-php-log-level.conf` loads before `zz-tent-1-overrides.conf`. The position of the identity file needs no file-name assertion, since the identity check proves it by behaviour.
- Update `docs/agents/architecture.md` and `docs/guides/tent/reference.md` for the new load order, and add to the reference how to restore the previous `ServerTokens` / `ServerSignature` values through `tent.d` and `X-Powered-By` through a `zz-*.ini` file, including that a `ServerTokens` / `ServerSignature` set in a custom `conf-enabled` file should move to `tent.d`.
- `php:8.4-apache` was confirmed to enable `conf-enabled/security.conf` with `ServerTokens OS`, `ServerSignature On` and `TraceEnable Off`.
- In `image_config`, add a `CHECK_SERVER_IDENTITY` variable, empty by default and `true` for `tent` only. It gates both checks below.
- In `CHECK_PHP`, pass the flag in as an environment variable and assert `expose_php` with the existing `$isOff` and `$got` helpers, skipping the assertion for the other images:

```php
if (getenv('CHECK_SERVER_IDENTITY') && !$isOff('expose_php')) {
    $failures[] = 'ini expose_php: expected off, got ' . $got('expose_php');
}
```

- Add a `CHECK_SERVER_IDENTITY_SH` script, in the style of the other Apache checks: `trap ':' TERM` (Apache signals its whole process group on shutdown), a readiness poll that accepts any status (no `curl -f`, since `/` answers `404`), CR stripped from the headers, and every failure collected and reported together. It runs from inside the container, so no port is published.
- Run it from `check_image` in two fresh containers, as the image's default user: one with nothing mounted, one with a world-readable `tent.d` drop-in setting `ServerTokens Major` and `ServerSignature On`.

| Request | Default | With the `tent.d` drop-in |
| --- | --- | --- |
| `/probe` (`404` produced by Tent) | `404`, exactly `Server: Apache`, no `X-Powered-By` | `404`, exactly `Server: Apache/2`, no `X-Powered-By` |
| `/%2f` (`404` raised by Apache itself) | Same header assertions; the body is Apache's error page, with no `<address>` and no `Apache/` | Same header assertions; the body carries the `<address>Apache/2 ` footer |

`/%2f` is used for the Apache-generated page because it relies only on a core default (`AllowEncodedSlashes Off`), not on Debian's `/icons/` alias. A `404` from Tent never carries a footer, so it cannot prove the footer is gone.

- No PHP class, interface or method changes. No change to `loader.php`, since no new runtime class is introduced.
- Filtering `X-Powered-By` coming from upstream backends is out of scope and needs no follow-up issue: a custom middleware can drop it in `processResponse` using `Response::headers()` and `Response::setHeaders()`.

### Testing

This change has no PHPUnit surface: it is shipped as image configuration. Verification lives in the CI image check, in the same place the #329 ini assertions already live.

- `scripts/build_docker_image.sh`, `CHECK_PHP` (tent only): `expose_php` is off.
- `scripts/build_docker_image.sh`, `CHECK_SERVER_IDENTITY_SH` (tent only): the default and `tent.d` override cases described in the implementation notes. The override case also proves the footer assertion can detect a footer.
- The existing access-log drop-in case must keep passing, which covers the moved `tent.d` include for `LogFormat`.
- A prototype of the HTTP check, run on `arm64` with the proposed files mounted over a locally built image, failed on the unchanged image, passed with the change, and failed on the override case when the identity file loaded after `tent.d`.
- `.circleci/config.yml`: no new job. `verify-tent-linux` and `verify-tent-macos` already build the tent image with `--load` and run `check_image` for `amd64` and `arm64`.
- Manual confirmation before closing the issue:

```bash
docker build -f dockerfiles/tent/Dockerfile --build-context tent-assets=dockerfiles/tent source -t tent:local
docker run --rm --entrypoint php tent:local -i | grep expose_php        # expect "Off"
docker run --rm -p 8080:80 tent:local                                   # expect 404 with no X-Powered-By
curl -sSI http://127.0.0.1:8080/any | grep -Ei 'x-powered-by|^server'
curl -sS http://127.0.0.1:8080/%2f                                     # expect no version footer
```

### Security considerations

- **What this protects:** automated scans can no longer read the PHP or Apache version from responses or from Apache's error pages.
- **What it does not do:** it fixes no vulnerability, so keeping the base image patched remains the real control.
- **What can still be inferred:** `Server: Apache` still names the software, and upstream headers can still reveal the backend's stack.
- **`tent.d` loading last:** it can override more settings, such as `TraceEnable`. This grants no new access, since whoever can mount files there already controls the container's configuration.
- **Error log:** the startup line still lists the Apache version, visible only to people with log access.

Performance is unaffected at runtime. CI gains two short-lived containers in each `tent` image check.
