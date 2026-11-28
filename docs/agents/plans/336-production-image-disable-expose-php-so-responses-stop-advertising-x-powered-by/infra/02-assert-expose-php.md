# Assert expose_php

In `scripts/build_docker_image.sh`:

1. In `image_config`, initialise `CHECK_SERVER_IDENTITY=""` with the other per-image extras, set it to `true` in the `tent` branch only, and mention it in the comment above those variables.
2. In `check_image`, pass it to the `CHECK_PHP` container with `-e "CHECK_SERVER_IDENTITY=${CHECK_SERVER_IDENTITY}"`.
3. In `CHECK_PHP`, after the `display_errors` block (so `$isOff` and `$got` are defined), add:

   ```php
   if (getenv('CHECK_SERVER_IDENTITY') && !$isOff('expose_php')) {
       $failures[] = 'ini expose_php: expected off, got ' . $got('expose_php');
   }
   ```

   Extend the comment above `CHECK_PHP` to say this applies to the production image only. Assert nothing about `expose_php` on the other images.

## Files to Change
- `scripts/build_docker_image.sh` — new flag and `CHECK_PHP` assertion.
