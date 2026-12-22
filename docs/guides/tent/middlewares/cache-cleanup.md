# `CacheCleanupMiddleware`

Deletes stale `FileCacheMiddleware` cache directories when a mutating request (`POST`, `PATCH`, `PUT`, `DELETE`) arrives, before the request is forwarded upstream. Use it alongside `FileCacheMiddleware` so writes don't leave outdated `GET` responses cached.

Invalidation is atomic: each cache directory is first renamed into the [`.tent-trash` folder](file-cache.md#the-tent-trash-folder) and then deleted, so readers never see a partially deleted directory (if the rename is not possible, a warning is logged and the directory is deleted in place).

Cleanup never reaches outside `location`. The following are refused, leaving the cache untouched, and logged at `warn` level (`cache cleanup refused — …`):

- paths with `.` or `..` segments, so `custom` targets must not contain them;
- directories whose parent resolves outside `location`, so cache subdirectories must not be symlinks. `location` itself may be a symlink (e.g. to a Docker volume): symlink it instead.

Unsafe cleanup paths (with a `.` or `..` segment, or a NUL byte) are refused with a `warn` line ending in `reason: unsafe path`, as described in [Path safety](../cache-configuration/path-limits.md#path-safety).

```php
[
    'class'    => 'Tent\Middlewares\CacheCleanupMiddleware',
    'location' => './cache',
    'clear'    => ['collection', 'entity'],
    'custom'   => [
        '/games/:game_slug/photo_upload' => [
            '/games.json',
            '/games/:game_slug.json',
        ]
    ]
]
```

- **`location`** (required) — must match the `location` used by the corresponding `FileCacheMiddleware`.
- **`clear`** (optional) — which cache directories to delete. Defaults to `['collection']` on `POST`, and `['collection', 'entity']` on `PATCH`, `PUT`, `DELETE`.
  - `collection` — the parent-resource cache dir, e.g. a write to `/users/1` clears `{location}/users/GET/`.
  - `entity` — the cache dir for the specific resource path, e.g. `{location}/users/1/GET/`. Has no effect on single-segment paths (e.g. `/users`).
- **`custom`** (optional) — maps a `:placeholder` route pattern to an explicit list of cache path templates to clear when a mutating request matches it. On a match, the captured placeholder values are substituted into every target template (e.g. the actual `game_slug` value fills in `:game_slug` in `/games/:game_slug.json`) before that concrete path's cache is cleared. More than one `custom` pattern may match the same request, and all matches apply. `custom` is additive — it never replaces `clear`'s `collection`/`entity` cleanup; both run for a matching mutating request.
  - Supported placeholders (matched exactly or by suffix):
    - `:slug` or `:xxx_slug` — letters, digits, dashes, underscores (`[A-Za-z0-9_-]+`).
    - `:id` or `:xxx_id` — digits only (`[0-9]+`).
    - `:uuid` or `:xxx_uuid` — canonical UUID shape (`[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}`).
  - Any other placeholder name is a configuration error.
  - In the example above, a `POST /games/space-invaders/photo_upload` clears `{location}/games.json/GET/` and `{location}/games/space-invaders.json/GET/`, in addition to whatever `clear` targets apply.

Place it **before** the handler so the cleanup happens ahead of the upstream call, allowing `FileCacheMiddleware` to re-cache the fresh response afterwards.

[← Back to Middlewares](../middlewares.md)
