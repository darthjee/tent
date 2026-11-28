# Ship the production configuration

1. In `dockerfiles/tent/php/tent.ini`, add `expose_php = Off`, with a `;` comment in the file's style: it suppresses the `X-Powered-By` header mod_php appends to every response, and the proxy must not advertise its runtime version.
2. Add `dockerfiles/tent/apache/zz-tent-0-server-identity.conf`:

   ```apache
   # Apache identity is not Tent's to advertise: ServerTokens Prod reduces the
   # Server header to "Apache", ServerSignature Off removes the version footer from
   # error pages and directory listings. Must sort after the distribution's
   # security.conf, which sets the defaults, and before zz-tent-1-overrides.conf.
   ServerTokens Prod
   ServerSignature Off
   ```

3. Add `dockerfiles/tent/apache/zz-tent-1-overrides.conf`:

   ```apache
   # Consumer overrides: always win, because this file sorts last in conf-enabled.
   IncludeOptional /etc/apache2/tent.d/*.conf
   ```

4. In `dockerfiles/tent/apache/00-tent-access-log.conf`, remove the `IncludeOptional` line and the "Consumer overrides" comment above it.
5. In `dockerfiles/tent/Dockerfile`, add a `COPY --from=tent-assets` line for each new file next to the two existing `conf-enabled` ones, before the `RUN` step that calls `apache2ctl -t`. Rewrite the comment block above them: it says `00-tent-access-log.conf` includes `tent.d`. It must now say that `zz-tent-1-overrides.conf` includes it and has to sort last, and that the identity file sorts after `security.conf`.
6. In `scripts/build_docker_image.sh`, update `CHECK_PHP_LOG_LEVEL_SH` and the comment above it: replace `access_conf=00-tent-access-log.conf` with the overrides file, and assert that `00-tent-0-php-log-level.conf` loads before `zz-tent-1-overrides.conf`. Add no file-name assertion for the identity file; step 03 proves its position by behaviour.

## Files to Change
- `dockerfiles/tent/php/tent.ini` — add `expose_php = Off`.
- `dockerfiles/tent/apache/zz-tent-0-server-identity.conf` — new.
- `dockerfiles/tent/apache/zz-tent-1-overrides.conf` — new.
- `dockerfiles/tent/apache/00-tent-access-log.conf` — drop the `tent.d` include.
- `dockerfiles/tent/Dockerfile` — two `COPY` lines and the load-order comment.
- `scripts/build_docker_image.sh` — log-level load-order assertion.
