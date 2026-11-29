# Image checks and fixture in run.sh

Add two image-level steps to `harness/run.sh`. Both run after the existing "image not found" check and **before** `compose up`, without the configuration mount, so they inspect what actually ships.

1. **Image cleanliness.** Run `docker run --rm --entrypoint sh "$IMAGE" -c '! grep -rq "namespace Harness" /var/www/html'`. On success, report `pass "image no harness code"`, with `SERVICE` set to something like `image`. On failure, `fail` with a message that the image ships harness code.
   - `pass` / `fail` depend on `SERVICE` / `REQUEST_PATH`. Set them so the line reads `PASS image - no harness code`, or similar.
2. **500-body fixture.** Read `ServerErrorResponder::BODY` from the image under test into `$TMP/server_error.body`, byte exact:
   ```bash
   docker run --rm --entrypoint php "$IMAGE" -r \
     'require "/var/www/html/lib/service/ServerErrorResponder.php"; echo Tent\Service\ServerErrorResponder::BODY;' \
     >"$TMP/server_error.body"
   ```
   - Verify the in-image path of `ServerErrorResponder.php` first (`dockerfiles/tent/Dockerfile` shows where `source/source/` lands).
   - Fail clearly if the command fails or prints nothing.
   - For the dev services, read the same constant from the working tree with the `tent_harness_dev_guard` image (`"${COMPOSE[@]}" run --rm --no-deps -T --entrypoint php tent_harness_dev_guard -r 'require "/home/app/app/source/lib/service/ServerErrorResponder.php"; echo ...::BODY;'`) into `$TMP/server_error.dev.body`, or reuse the production bytes if both are proven identical. Read the constant, never `respond()` output.
   - Expected value today: `Internal Server Error`, with no trailing newline. Never hardcode it in `run.sh`.

## Files to Change

- `harness/run.sh` — image-cleanliness check and fixture extraction before `compose up`; header comment updated to describe them.
