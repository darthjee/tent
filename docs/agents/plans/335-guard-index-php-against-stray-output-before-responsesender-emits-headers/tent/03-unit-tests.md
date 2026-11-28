# Unit tests

Create `source/tests/unit/lib/service/OutputGuardTest.php` (PHPUnit 9, namespace consistent with the sibling `ResponseSenderTest`). This is the only automated gate: there is no integration suite (#334 tracks the end-to-end scenario).

Setup:

- **Real buffers, no doubles.** Each test calls `start()`, echoes stray content, calls `discard()`, then asserts `ob_get_level()` equals its value before `start()` and that nothing leaked (`$this->expectOutputString('')`). PHPUnit's own buffer sits below the recorded base level and must survive. Its risky-test check on unclosed buffers catches leaks.
- `Logger::setInstance(new CapturingLoggerInstance())` (`Tent\Tests\Support\Log\CapturingLoggerInstance`, `->lines` holds `[level, message]`) where lines are asserted; `NullLoggerInstance` otherwise. Restore in `tearDown()`.
- `fromEnvironment()` tests: `putenv('TENT_OUTPUT_GUARD=…')` / `putenv('TENT_OUTPUT_GUARD')` to unset, restoring the previous value in `tearDown()`.

Cases:

- `fromEnvironment()` maps unset, empty, whitespace, `off`, `log`, `discard`, `LOG` (case-insensitive) and an unknown value to the expected mode.
- An unknown value writes the unknown-value `warn` line at `discard()` (once, even with two `discard()` calls). A valid value writes none.
- Mode `off`: `start()` opens no buffer (`ob_get_level()` unchanged). Echoed content is not swallowed (`expectOutputString('stray')`), and `discard()` is a no-op.
- `discard()` drops buffered content, and the level returns to the base level.
- Mode `log` with content writes the `warn` byte-count line (exact byte count) and the `debug` excerpt line.
- The excerpt is capped at 200 bytes with `…(truncated)`. `\n`, `\r`, `\t` and `\x00` are escaped, so each log line is a single line.
- Modes `discard` and `off` write no log line. An empty buffer writes no line in any mode.
- `discard()` twice is safe; the second call does nothing and logs nothing.
- `capture()` called directly with several chunks larger than the excerpt always returns `''`, counts every byte, and keeps only 200 bytes.
- Output larger than `CHUNK_SIZE` (for example 3 × 4096 bytes) is fully counted and fully dropped.
- A nested buffer opened after `start()` and left open is closed by `discard()`, and its content is counted.
- A buffer opened before `start()` (simulating ini `output_buffering`) survives `discard()`. The test closes it itself and checks its own content is intact.
- User code closing the guard's buffer (`ob_end_clean()` once after `start()`) makes `discard()` touch no buffer and, in mode `log`, write the early-close `warn` line.
- `discard()` after the guard is already closed (simulating `ResponseSender::send()` throwing after the first discard) is a no-op.

## Files to Change

- `source/tests/unit/lib/service/OutputGuardTest.php` — new test class.
