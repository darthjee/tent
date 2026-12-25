# Production Docker build stage

Add a Node build stage to `dockerfiles/tent/Dockerfile` that builds `frontend/` and copies its output into the final image, since the production build context is `source/` (`scripts/build_docker_image.sh`'s `image_config()` for the `tent` image sets `CONTEXT="source"`), not the repo root — `frontend/` needs to be wired in as an extra named build context, the same mechanism already used for `tent-assets=dockerfiles/tent`.

- In `scripts/build_docker_image.sh`'s `image_config()`, extend the `tent` case's `EXTRA_BUILD_CONTEXT` to also name `frontend/` (e.g. `frontend-src=frontend`). Check `buildx_base_cmd()` (around line 1041): it currently passes a single `--build-context "$EXTRA_BUILD_CONTEXT"` from one string — extend it (e.g. split on a delimiter, or pass multiple `--build-context` flags) to support the `tent` image needing two extra contexts (`tent-assets` and the new one) at once.
- In `dockerfiles/tent/Dockerfile`, add a build stage before the existing `base` stage:
  ```dockerfile
  FROM node:22 AS frontend-build
  WORKDIR /frontend
  COPY --from=frontend-src package.json package-lock.json ./
  RUN npm ci
  COPY --from=frontend-src . .
  RUN npm run build
  ```
  (confirm the exact Node version against `frontend/package.json`'s `engines` field, once [frontend/01](../frontend/01-scaffold-the-app.md) sets it, or against whatever version `darthjee/node` — the image `frontend_dev` already uses — pins.)
- After the existing `COPY source/ /var/www/html/` line, add:
  ```dockerfile
  COPY --from=frontend-build /frontend/dist /var/www/html/static/setup/
  ```
- Confirm the final image still has `app` ownership on the new `static/setup/` tree (the existing `RUN useradd ... chown app:app -R /var/www/html ...` runs before `USER app`/`COPY source/`, so a `COPY --chown=app:app` on the new line is simplest, rather than relying on build order).

## Files to Change

- `dockerfiles/tent/Dockerfile` — add the `frontend-build` stage and the `COPY --from=frontend-build` line.
- `scripts/build_docker_image.sh` — extend `image_config()`'s `tent` case and `buildx_base_cmd()` to pass two extra build contexts.
