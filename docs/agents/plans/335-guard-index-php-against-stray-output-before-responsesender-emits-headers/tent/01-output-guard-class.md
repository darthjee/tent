# OutputGuard class

Create `Tent\Service\OutputGuard` (`final`) in `source/source/lib/service/OutputGuard.php`, with full docblocks following the repository style.

**Load-time constraint**: the file is required before `loader.php`, so it must have no top-level code and nothing evaluated at load time that references another Tent class. `use Tent\Log\Logger;` is fine (resolved lazily); `Logger` may only be called inside `discard()`.

Members:

- Constants `MODE_OFF = 'off'`, `MODE_LOG = 'log'`, `MODE_DISCARD = 'discard'`, private `CHUNK_SIZE = 4096`, private `EXCERPT_BYTES = 200`.
- State: `string $mode`, `?string $invalidValue`, `bool $started`, `bool $closed`, `int $baseLevel`, `int $discardedBytes`, `string $excerpt`.
- `__construct(string $mode = self::MODE_DISCARD, ?string $invalidValue = null)`. No injected callables: the guard calls `ob_*` directly (they work under PHPUnit, unlike `header()`).
- `static fromEnvironment(): self`: `$raw = getenv('TENT_OUTPUT_GUARD')`. `false`, or empty after `trim()`, gives `discard`. A lowercased value in the three modes gives that mode. Anything else gives `new self(MODE_DISCARD, $raw)`.
- `start(): void`: returns immediately in mode `off` or if already started. Otherwise records `$this->baseLevel = ob_get_level()` **before** calling `ob_start([$this, 'capture'], self::CHUNK_SIZE)`, then sets `started`. Buffers below the base level (ini `output_buffering`, `zlib.output_compression`, PHPUnit's own) are never touched.
- `capture(string $chunk, int $phase): string`: adds `strlen($chunk)` to `discardedBytes`. Appends to `excerpt` until it holds `EXCERPT_BYTES` bytes. **Always returns `''`.** It must not call any `ob_*` function, echo, or log (PHP forbids output from within an output handler). PHP also calls it at shutdown on a fatal error, which is what keeps fatal-error content from leaking.
- `discard(): void`: idempotent. Does nothing if not started or already closed, except that the unknown-value warning is still written once (see below). Otherwise it sets `closed = true`, then:
  - If `ob_get_level() <= baseLevel`, user code closed the guard's buffer. Touch no buffer; in mode `log`, write the early-close `warn` line.
  - Otherwise unwind: while `ob_get_level() > baseLevel + 1`, call `ob_end_flush()` so a user buffer's content flows into the guard's buffer and is counted. Break out of the loop if it returns `false` (a non-removable buffer) so it can never loop forever. Then `ob_end_clean()` the guard's own buffer, which hands the remaining content to `capture()` and drops it.
  - In mode `log` with `discardedBytes > 0`: write the `warn` byte-count line and the `debug` excerpt line.
  - If `invalidValue !== null`: write the unknown-value `warn` line (once, guarded by its own flag, so the `finally` call does not repeat it).
- Private `escape(string $raw): string`: replaces `\n`, `\r` and `\t` with those escapes and other `0x00-0x1F` / `0x7F` bytes with `\xHH` (`preg_replace_callback`). Used for the excerpt, and for the invalid value, which is also truncated to `EXCERPT_BYTES`. Add `…(truncated)` to the excerpt when `discardedBytes > EXCERPT_BYTES`.

Log strings are exactly those in [plan.md](../plan.md#shared-contracts).

## Files to Change

- `source/source/lib/service/OutputGuard.php` — new class.
