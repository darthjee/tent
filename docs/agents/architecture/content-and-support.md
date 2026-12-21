# Content and Support Classes

## Content (`source/source/lib/content/`)

Cache and file abstractions used by `FileCacheMiddleware`: `Cache`, `File`, `FileCache`, `CacheHit`, `ResponseContent`, `HeaderFilter`, `ExcludedHeaderFilter`, `AllowedHeaderFilter`, and `HeaderFilterBuilder`.

The request-middleware chain stops at the first middleware which sets a response, so anything that has to react to a cache hit runs in the response phase, which visits every middleware of the handler. On a hit (only), `FileCacheMiddleware` records a `CacheHit` on `ProcessingRequest` (not on `RequestInterface`): the served `FileCache` entry plus its `HeaderFilter`. `CacheStalenessMiddleware::processResponse()` acts only on responses whose request carries it, and its `BackgroundRefresher` rewrites that entry with that filter; its own header filter options are deprecated and ignored. `FileCacheMiddleware::processResponse()` never writes a response back into the entry it was served from, so a refresh eviction is not undone by middleware ordering. On SAPIs without `fastcgi_finish_request()` (including the shipped mod_php image) the refresh runs synchronously.

Refreshes of an entry are debounced by its `.refreshing` sentinel, which holds the time it was written and expires, so that a refresh whose process died does not block the entry. A sentinel older than `sentinel_ttl_seconds` (default 60s, twice the refresh cURL timeout and independent of `maxAgeSeconds`; `<= 0` never expires) is overwritten, the refresh is scheduled again and a `warn` is logged. Its age comes from the stored timestamp, falling back to `filemtime()` when that is missing, invalid or more than one TTL ahead; a sentinel which cannot be dated keeps debouncing. Only regular files are read, at most 32 bytes, so a FIFO or a device is never opened. A finishing refresh removes the sentinel only while it still holds the timestamp that refresh wrote (already unique across a takeover, as the taker writes at least one TTL later). One taken over is left to its new owner and logs a `warn` (the TTL is lower than the real refresh duration), while a missing, unreadable or never written one logs a `debug` line and removes nothing. The injectable `$clock` constructor argument (not exposed by `build()`) both dates and ages sentinels. The debounce is not a lock: the check and the unlink are not atomic, and concurrent stale hits, a slow refresh outliving the TTL or a backwards clock step can still duplicate a refresh.

`CacheDirCleaner` (with `CacheDirResolver`) deletes cache directories on behalf of `CacheCleanupMiddleware`. Both it and `FileCache::remove()` tolerate other writers deleting the same entries concurrently, by removing through `SafeRemover`: anything already gone is success, while a real failure is logged and never thrown. `CacheDirCleaner` restarts a walk interrupted by a vanished directory (3 attempts in total) and unlinks symbolic links without following them.

Invalidation is rename-then-delete: `CacheDirCleaner` first moves the target directory, with a single `rename()`, into `<base>/.tent-trash/<unix-ts>.<16 hex chars>` and then deletes that private tree. Readers see the invalidation atomically, and new cache writes never land in the tree being deleted. The trash folder is created on demand and never removed. A symbolic link standing in place of the target is unlinked without being renamed.

- A lost rename race (the source is gone after the failed `rename()`) counts as already gone: nothing is logged and nothing is walked.
- A real rename failure, or an unusable trash (a link, a regular file, or a folder that cannot be created), logs a `warn` and falls back to deleting the directory in place.
- The `cache cleared — dir: <original path>` debug line is logged when this call won the rename (or, on the fallback path, removed the directory).
- After its own deletion, each `clean()` / `cleanPath()` call sweeps at most one orphan: a trash entry older than a 10-minute grace period (by the timestamp in its name), claimed by renaming it to a new entry name before deleting it (`cache trash orphan swept — entry: <name>` at `debug`). Names not matching the entry pattern are left alone.

`CacheTrash` is the single source of truth for the folder name, the entry names and the reserved path rule shared by `FileCache` and `CacheDirCleaner`: a resolved cache path which, after lexical normalization (`FileUtils::normalizePath()`) and compared case-insensitively, equals or lies under `<base>/.tent-trash` is reserved. `FileCache` never reports a hit, stores or removes anything for it, and a cleanup target resolving there is a no-op.

Unsafe paths have one lexical definition, `FileUtils::hasSafeSegments()`: a segment which is exactly `.` or `..`, or a NUL byte. `FileCache` applies it to the request path and method (rewritten paths included) and makes such an entry inert, like a trash entry: no read, write, removal or directory creation, and a `warn` is logged, while the request is still proxied. `CacheDirCleaner` refuses such paths up front with a `warn`, and `CacheDirResolver` returns `null` for them as defence-in-depth.

Overlong paths make an entry inert in the same way, through a lexical byte-length check in the `FileCache` constructor, run after the unsafe check: a request path segment, the method or a cache file name above 255 bytes, or a body/meta path above 4094 bytes (PHP's filesystem functions reject 4095, one byte short of what the kernel takes with `PATH_MAX` 4096). The location counts only towards the path total. Both file limits reserve `FileCache::DERIVED_SUFFIX_HEADROOM` (the `writeAtomically()` temporary suffix), so any longer suffix appended to a cache file path requires a larger headroom; a spec guards `CacheStalenessMiddleware::REFRESH_SENTINEL_SUFFIX` against it. A single `warn` (`reason: path too long`, path and method truncated to 200 bytes) is logged per request, tracked on `ProcessingRequest`. Any other directory creation failure is silenced and logged as `cache store skipped — …`, so the cache layer never prints a PHP warning into the response.

Symbolic links are checked on writes, not on reads. Before and after creating the entry directory, `FileCache::store()` checks with `FolderLocation::contains()` (shared with `CacheDirCleaner`) that it, or its deepest existing ancestor, resolves inside the real cache location; otherwise nothing is written and `cache store skipped — …` is logged at `warn`. The location itself may be a symbolic link, or not exist yet. The body, the metadata (written last, as the commit marker) and the `.refreshing` sentinel are written by `FileUtils::writeAtomically()` (temporary file, `chmod 0644`, `rename()`), which replaces a link standing at the target. Cache directories, `.tent-trash` included, are created with mode `0755`, which the umask may only reduce. The read path makes no `realpath()` check, so the cache directory must still be writable only by tent. Neither the sentinel nor `FileCache::remove()` is containment-checked, so both can reach outside through a directory link, and the window between the check and the write (TOCTOU) is accepted.

Cache hits are read through `CacheContentReader` (`source/source/lib/service/`), which only accepts a `FileCache` and skips `RequestPathValidator`, as the entry has already screened the path. Static files are still read through `ResponseContentReader`, which applies the validator.

## HTTP Client (`source/source/lib/http/`)

Thin abstraction over cURL: `HttpClientInterface`, `CurlHttpClient`, and `CurlHttpExecutor`. Used by proxy handlers to forward requests upstream. `UpstreamFailureNormalizer` decorates every proxy client and maps transport failures to `502` (or `504` on cURL timeout) instead of an empty `200`; `connect_timeout`/`timeout` options configure the default `CurlHttpClient`. `BackgroundRefresher` uses an undecorated client with the default timeouts: a result with a non-zero cURL `errno` counts as a failed refresh, which never replaces or evicts the cache entry.

## Utils (`source/source/lib/utils/`)

Internal helpers: `CacheFilePath` (cache key generation), `ContentType` (MIME mapping), `CurlUtils`, `FileUtils`, `StringUtils`, `HttpCodeMatcher` (wildcard HTTP code matching like `"2xx"`), and `SafeRemover` (concurrency-tolerant file and directory removal).

`SafeRemover::removeFile()` / `removeDir()` return a `RemovalResult` enum: `Removed`, `AlreadyGone` (the path no longer exists after the failed operation; nothing logged) or `Failed` (the path still exists). On `Failed`, `SafeRemover` itself logs `cache removal failed — file|dir: <path> — <error>` at `warn` level, so callers do not log removal failures.

## Validators (`source/source/lib/validators/`)

`RequestPathValidator` — validates the resolved path for `StaticFileHandler` (guards against path traversal, returns 403/404 as appropriate).

## Exceptions (`source/source/lib/exceptions/`)

`FileNotFoundException` and `InvalidFilePathException` — thrown by `StaticFileHandler` and caught to produce the correct HTTP error response.

## Class Loading (`loader.php`)

There is **no Composer PSR-4 autoload** for runtime classes. Every new class file must be added explicitly via `require_once __DIR__ . '/lib/...'`:

- Tent app → `source/source/loader.php`
- Dev API → `dev/api/source/loader.php`

Rules: one `require_once` per file, dependency-first ordering (interfaces/base classes before concrete implementations), grouped by domain (`middlewares`, `models`, `matchers`, etc.).

[← Back to Architecture](../architecture.md)
