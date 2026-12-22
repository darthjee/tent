# Cache Path Safety and Length

## Path safety

Cache entries are stored under `<location>/<request path>/<METHOD>`, so a request which could traverse outside the cache root, `location`, is never cached. This is the case when its path or its HTTP method has:

- a segment which is exactly `.` or `..`, as in `/users/../admin`;
- a NUL byte.

Such a request is proxied upstream as usual, just without caching: nothing is read from the cache, nothing is written to it and no directory is created. A `warn` line is logged (`cache bypassed — path: <path>, method: <method>, reason: unsafe path`). The check applies to the path the cache receives, so it also covers paths rewritten by a middleware. In the shipped Apache image, dot segments in the raw request line can reach tent, which is why tent checks them itself.

The same rule applies to the cleanup targets of [`CacheCleanupMiddleware`](../middlewares/cache-cleanup.md#cachecleanupmiddleware): an unsafe path is refused with a `warn` line (`cache cleanup refused — path: <path>, reason: unsafe path`) and nothing is deleted for it.

Only whole segments are matched, so the following are not unsafe:

- names such as `...`, `..foo` or `a..b`;
- dot-prefixed names such as `.git`;
- percent-encoded sequences such as `%2e%2e`: tent does not URL-decode the path, so in its cache path they are literal names.

> **Trust boundary**: the cache directory must still be writable only by tent, as symbolic links are checked when a response is stored, but not when it is read:
>
> - storing a response never follows a symbolic link out of `location`. If the entry directory resolves outside it, nothing is stored, a `warn` line is logged (`cache store skipped — path: <path>, method: <method>, reason: resolves outside cache location`) and the response itself is unaffected;
> - a symbolic link standing in place of a cache file is replaced by a regular file when tent writes that file, leaving the link's target untouched;
> - `location` itself may be a symbolic link (e.g. to a Docker volume), and links resolving inside it keep working;
> - tent creates cache directories with mode `0755` and cache files with mode `0644`, so a permissive umask cannot make them group- or world-writable. Files are `0644` whatever the umask, while a stricter umask can further restrict directories;
> - cache **reads** are not checked for symbolic links, to keep cache hits free of extra filesystem calls. A hit can therefore be served from outside `location`, and what follows a hit (e.g. [`CacheStalenessMiddleware`](../middlewares/cache-staleness.md#cachestalenessmiddleware) removing a stale entry) is not confined to it either.

## Path length

Since each segment of the request path becomes a directory name, a request which the filesystem cannot hold is never cached. This is the case when:

- a segment of its path, or its HTTP method, is longer than 255 bytes;
- the path of its cache file, including the cache `location`, would be longer than 4094 bytes (the longest path PHP accepts where `PATH_MAX` is 4096);
- the name of its cache file would be longer than 255 bytes, which only a [custom request hasher](../creating-request-hashers.md) returning a long hash can cause.

Both cache file limits include 21 bytes reserved for the temporary files used while writing, so a hash may have up to 224 bytes. Lengths are counted in bytes on the path as received, which tent does not URL-decode: `%41` counts as 3 bytes, and duplicate slashes count too.

Such a request is proxied upstream as usual, just without caching: the response is unaffected, and nothing is read from, written to or removed from the cache. A single `warn` line is logged (`cache bypassed — path: <path>, method: <method>, reason: path too long`), where a path (or method) longer than 200 bytes is cut to its first 200 bytes, followed by `… (<N> bytes)`, `<N>` being its full length. A request which is also unsafe (see [Path safety](#path-safety)) is only reported as such.

Any other failure to create a cache directory (e.g. permissions, a full or read-only disk, or a filesystem with lower limits) only skips the store too: a `warn` line is logged (`cache store skipped — path: <path>, method: <method>, reason: <error message>`) and the response is never affected.

[← Back to Cache Configuration](../cache-configuration.md)
