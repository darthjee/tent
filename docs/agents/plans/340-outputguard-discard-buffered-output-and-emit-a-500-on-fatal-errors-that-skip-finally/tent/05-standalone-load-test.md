# Standalone load test

Lock in the rule that `OutputGuard.php` and `ServerErrorResponder.php` have no load-time dependency, since both must work before `loader.php` runs (for example when the failure happens inside the loader).

Add a test that runs a bare PHP subprocess:

- `exec(escapeshellarg(PHP_BINARY) . ' -n -r ' . escapeshellarg($code) . ' 2>&1', $output, $status)`. `-n` loads no ini file, and there is no autoloader and no test bootstrap.
- `$code` requires `.../lib/service/ServerErrorResponder.php` and `.../lib/service/OutputGuard.php` (absolute paths built from `__DIR__`), instantiates `new \Tent\Service\ServerErrorResponder()` and `new \Tent\Service\OutputGuard()`, and echoes `ok`. It must **not** call `start()`.
- Assert `$status === 0` and that the output is exactly `ok`, so any warning or fatal fails the test.

`use Tent\Log\Logger;` in `OutputGuard.php` is fine: `use` does not load the class. Only actually referencing `Logger` at load time, or a `require` of a lib file, would break this test.

## Files to Change

- `source/tests/unit/lib/service/StandaloneLoadTest.php`: new test.
