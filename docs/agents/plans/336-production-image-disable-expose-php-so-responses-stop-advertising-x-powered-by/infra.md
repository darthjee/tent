# Infra Plan: Production image: disable expose_php so responses stop advertising X-Powered-By

Main plan: [plan.md](plan.md)

## Shared contracts

You produce the behaviour the docs describe. Keep these names and values exact:

- `dockerfiles/tent/php/tent.ini` sets `expose_php = Off`.
- `dockerfiles/tent/apache/zz-tent-0-server-identity.conf` sets `ServerTokens Prod` and `ServerSignature Off`.
- `dockerfiles/tent/apache/zz-tent-1-overrides.conf` holds `IncludeOptional /etc/apache2/tent.d/*.conf`, which is removed from `00-tent-access-log.conf`.
- Both new files go to `/etc/apache2/conf-enabled/` under the same names.
- A `tent.d` drop-in wins over the identity file and the distribution's `conf-enabled` files.
- Only the `tent` image changes. `dev_tent`, `dev_tent-base` and `tent-test` keep their current behaviour.

## Steps

- [01 — Ship the production configuration](infra/01-ship-configuration.md)
- [02 — Assert expose_php](infra/02-assert-expose-php.md)
- [03 — Check the server identity over HTTP](infra/03-check-server-identity.md)

## CI Checks

Use `ARCH=arm64` on Apple silicon and `ARCH=amd64` otherwise.

- `dockerfiles/tent/`, `scripts/`: `make ci-verify-tent ARCH=<arch>` (CI jobs: `verify-tent-linux`, `verify-tent-macos`)
- `scripts/`, other images: `make ci-verify-base ARCH=<arch>` and `make ci-verify-tent-test ARCH=<arch>` (CI jobs: `verify-base-*`, `verify-tent-test-*`)
- Production image at runtime: `make ci-harness ARCH=<arch>`, after `ci-verify-tent` (CI step "End-to-end harness" of `verify-tent-linux`)

## Notes

- Prove the new checks can fail: temporarily undo `expose_php = Off`, then separately rename the identity file so it loads after the overrides file, and confirm `make ci-verify-tent` fails each time. Commit neither change.
- The same `check_image` runs in the tag release (`check-digest`), so a failing assertion also blocks publication. No change to `.circleci/config.yml` or the `Makefile` is needed.
- `harness/` is not to be changed.
