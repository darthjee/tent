# Unit tests for Response::setHeader()

Add tests to the existing `ResponseTest`, one behavior per test method, using the same construction style as the existing `testSetHeaders`:

- adds a header when none exists (`headers()` becomes `['X-Test: ok']`);
- replaces an existing header matched case-insensitively (`'x-test: old'`, then `setHeader('X-Test', 'new')` gives `['X-Test: new']`, with the caller's capitalization);
- replaces all lines of a repeated header (two `Set-Cookie` lines become a single `Set-Cookie: c=3`);
- leaves other headers and lines without `:` untouched and in their original order, with the new line appended last;
- returns sequential keys when the input array had gaps (e.g. `[0 => 'A: 1', 2 => 'B: 2']` gives keys `0, 1, ...`; assert with `array_keys` or `assertSame` against a list);
- strips `\r`/`\n` from name and value (`setHeader("X-A\r\n", "v\r\nInjected: 1")` gives `['X-A: vInjected: 1']` and returns `'vInjected: 1'`);
- throws `\InvalidArgumentException` for `''` and for a name that is only CR/LF;
- returns the value.

## Files to Change

- `source/tests/unit/lib/models/ResponseTest.php`: new test methods for `setHeader()`.
