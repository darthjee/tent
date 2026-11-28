# Product Dev Extending Plan: Production image: disable expose_php so responses stop advertising X-Powered-By

Main plan: [plan.md](plan.md)

## Shared contracts

The `infra` agent ships this behaviour in the `darthjee/tent` image; document it as stated:

- `expose_php = Off` in `/usr/local/etc/php/conf.d/tent.ini`: no `X-Powered-By` from Tent, static files included.
- `/etc/apache2/conf-enabled/zz-tent-0-server-identity.conf` sets `ServerTokens Prod` and `ServerSignature Off`: `Server: Apache` and no version footer on Apache's error pages.
- `/etc/apache2/conf-enabled/zz-tent-1-overrides.conf` includes `/etc/apache2/tent.d/*.conf` last, so a drop-in wins over the access-log presets, the log level, the server identity and the distribution's `conf-enabled` settings.
- Restore with `ServerTokens OS` and `ServerSignature On` in `tent.d`, and `expose_php = On` in a `zz-<name>.ini` file.
- Upstream headers, `X-Powered-By` included, are forwarded unchanged, except `Server`, which Apache replaces.
- The development and test images are unchanged.

## Implementation Steps

### Step 1 — Describe the server identity and the override order
In `docs/guides/tent/reference.md`:

- Add a "Server identity" section: what the production image sends, how to restore each value (with the `ini` and Apache examples and their mount paths), and what happens to upstream headers.
- In "Container paths", widen the `/etc/apache2/tent.d/` row to cover the server identity and the other Apache settings, link the new section, and add a row for `zz-tent-0-server-identity.conf`.
- In "Drop-in overrides", replace "after the presets" with the new rule: `tent.d` loads last in `conf-enabled`.

### Step 2 — Extend the upgrade note
Under "Upgrade note", add a separate paragraph and list for upgrading from an image without these settings:

- Anything reading `Server` or `X-Powered-By` sees `Server: Apache` and no `X-Powered-By` from Tent.
- Apache's error pages lose their footer.
- The PHP version disappears from the Apache startup line in the error log; the Apache version and `(Debian)` remain.
- Lines in `tent.d` which a distribution file used to override (for example `TraceEnable`) now apply.
- A custom `conf-enabled` file setting `ServerTokens` or `ServerSignature`, named to sort between `security.conf` and `zz-tent-0-server-identity.conf`, no longer wins: move the setting to `tent.d`.
- Images built `FROM darthjee/tent` inherit all of this.
- How to restore each previous value, linking the new section.

## Files to Change
- `docs/guides/tent/reference.md` — new section, container paths, drop-in wording and upgrade note.

## Notes
- Verify the restore examples against the built image (`make ci-verify-tent ARCH=<arch>`, after the `infra` change is in the working tree) before documenting them as working.
- Do not touch `docs/agents/` or `DOCKERHUB_DESCRIPTION.md`.
