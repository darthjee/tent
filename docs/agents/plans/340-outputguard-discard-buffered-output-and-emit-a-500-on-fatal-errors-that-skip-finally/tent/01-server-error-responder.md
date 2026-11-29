# Add ServerErrorResponder

Create `Tent\Service\ServerErrorResponder`, the dependency-free class that emits the synthetic 500. The guard decides *when* to call it, the responder decides *what* goes out. This keeps #335's rule that `OutputGuard` itself never touches status or headers.

- `final class ServerErrorResponder` in namespace `Tent\Service`, with no `use` of other tent classes and no `require`. Like `OutputGuard.php`, it is required before `loader.php`.
- Constructor: `?callable $headerRemover = null, ?callable $statusEmitter = null, ?callable $headerEmitter = null`. The defaults wrap `header_remove()`, `http_response_code($code)` and `header($line)`. Mirror `ResponseSender`'s docblocks explaining why they are injectable: `header()` does nothing under the CLI, and `http_response_code()` fails once output has started.
- `respond(): void`, in this order:
  1. `($this->headerRemover)()`;
  2. `($this->statusEmitter)(500)`;
  3. `($this->headerEmitter)('Content-Type: text/plain')`;
  4. `($this->headerEmitter)('Cache-Control: no-store')`;
  5. `echo 'Internal Server Error';`.
- Use only literal strings and no objects beyond the closures, because it may run right after an OOM.
- Class constants for the body and the header lines, so tests and callers share them.

Tests (`source/tests/unit/lib/service/ServerErrorResponderTest.php`):

- With recording closures, assert the exact sequence of calls (a single ordered log of `['remove']`, `['status', 500]`, `['header', 'Content-Type: text/plain']`, `['header', 'Cache-Control: no-store']`), and `expectOutputString('Internal Server Error')`.
- A no-argument instance can be constructed (smoke test of the defaults). Do not call `respond()` on it.

## Files to Change

- `source/source/lib/service/ServerErrorResponder.php`: new class.
- `source/tests/unit/lib/service/ServerErrorResponderTest.php`: new test.
