# Plan: Production image: disable expose_php so responses stop advertising X-Powered-By

Issue: [336-production-image-disable-expose-php-so-responses-stop-advertising-x-powered-by.md](../../issues/336-production-image-disable-expose-php-so-responses-stop-advertising-x-powered-by.md)

## Overview
The production `darthjee/tent` image stops advertising its software versions: `expose_php = Off` removes `X-Powered-By`, and a new Apache drop-in sets `ServerTokens Prod` and `ServerSignature Off`. The `tent.d` include moves to a file which sorts last in `conf-enabled`, so consumer overrides win. The image check asserts both the defaults and the override, and the docs describe the new behaviour and how to restore the old one.

## Agents involved

- [infra](infra.md)
- [product-dev-extending](product-dev-extending.md)

## Shared contracts

### Image configuration

| File (source under `dockerfiles/tent/`) | Path in the image | Content |
|------|------|------|
| `php/tent.ini` | `/usr/local/etc/php/conf.d/tent.ini` | adds `expose_php = Off` |
| `apache/zz-tent-0-server-identity.conf` (new) | `/etc/apache2/conf-enabled/zz-tent-0-server-identity.conf` | `ServerTokens Prod`, `ServerSignature Off` |
| `apache/zz-tent-1-overrides.conf` (new) | `/etc/apache2/conf-enabled/zz-tent-1-overrides.conf` | `IncludeOptional /etc/apache2/tent.d/*.conf` |
| `apache/00-tent-access-log.conf` | `/etc/apache2/conf-enabled/00-tent-access-log.conf` | the `tent.d` include and its comment are removed |

### Load order in `conf-enabled`

`00-tent-0-php-log-level.conf` → `00-tent-access-log.conf` → distribution files, `security.conf` among them → `zz-tent-0-server-identity.conf` → `zz-tent-1-overrides.conf`.

### Behaviour seen by consumers

- No `X-Powered-By` from Tent on any response handled by PHP, static files included.
- `Server: Apache` on every response; an upstream `Server` header is replaced by it (as today).
- No version footer on Apache's own error pages.
- A `*.conf` file in `/etc/apache2/tent.d/` wins over the access-log presets, the log level, the server identity and the distribution's `conf-enabled` settings.
- Restore `Server` and the footer with `ServerTokens OS` and `ServerSignature On` in `tent.d`. Restore `X-Powered-By` with `expose_php = On` in `/usr/local/etc/php/conf.d/zz-<name>.ini`.
- Upstream headers other than `Server`, `X-Powered-By` included, are forwarded unchanged.
- The `dev_tent`, `dev_tent-base` and `tent-test` images are unchanged.

## Coordinator work (architect)

`docs/agents/` belongs to no specialist, so the architect makes this change after the specialists finish, and commits it as its own commit.

Update `docs/agents/architecture.md`:

- **Apache access log:** `tent.d` is no longer included right after the presets. `zz-tent-1-overrides.conf` includes it last in `conf-enabled`, so a drop-in still wins over `TENT_ACCESS_LOG_FORMAT`, and now over the distribution's settings too.
- **PHP error output:** add `expose_php = Off` to the `tent.ini` bullet. The log-level file now has to sort before `zz-tent-1-overrides.conf`, not before an include in `00-tent-access-log.conf`.
- **Server identity (new subsection):** the two identity directives, why their file must sort after `security.conf` and before the overrides file, and that `scripts/build_docker_image.sh` checks the defaults and a `tent.d` override for the `tent` image only. The end-to-end harness is unchanged and keeps ignoring `Server` and `X-Powered-By`.

## Notes

- `DOCKERHUB_DESCRIPTION.md` and the "Source-tarball deployments" section of the reference guide are outside the issue's scope.
- Every behaviour above was tried by mounting the proposed files over a locally built `arm64` image, except the custom `conf-enabled` file case, which follows from the load order. The full `build_docker_image.sh` check has not been run with the change.
