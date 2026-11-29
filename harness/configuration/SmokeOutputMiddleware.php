<?php

namespace Harness;

use Tent\Middlewares\Middleware;
use Tent\Models\ProcessingRequest;

/**
 * Emits stray output and fails requests on purpose, for the end-to-end harness
 * only.
 *
 * This middleware DELIBERATELY BREAKS the "every byte sent to the client goes
 * through the Response" contract (see docs/creating-middlewares.md#output): it
 * prints and raises PHP diagnostics before the response is sent, which is the
 * failure the harness proves Tent's defences against. On demand, it also kills
 * the request: it is a crash switch that any client able to choose the path can
 * pull.
 *
 * It must never be placed in an image build context (`source/` or
 * `dockerfiles/tent/`): it is only mounted into the harness containers.
 *
 * TENT_HARNESS_EMIT selects what is emitted on every request: a comma separated
 * list of `warning` and `echo`, handled in order. Unset, empty and unknown items
 * emit nothing.
 *
 * TENT_HARNESS_FAIL is a comma separated allowlist of failure triggers. Unset or
 * empty means none, and unknown items are ignored. A request for
 * `/__harness/fail/<trigger>` fires <trigger>, after the stray output above, only
 * when it is listed; otherwise it is proxied like any other request. The
 * triggers, none of which lets the request reach the handler, are:
 *
 * - `exception`: throws an uncaught RuntimeException carrying MARKER;
 * - `error`: instantiates a class which does not exist (an uncaught Error);
 * - `fatal`: busy loops past a one second execution time limit;
 * - `oom`: allocates past a memory limit lowered for the current request;
 * - `swallow`: installs an exception handler which prints MARKER without
 *   rethrowing, then throws;
 * - `exit`: prints MARKER and calls exit() before the response is sent.
 */
class SmokeOutputMiddleware extends Middleware
{
    /**
     * @var string Secret shaped payload which must never reach a guarded client.
     */
    public const MARKER = 'tent-harness-marker-5e1f';

    /**
     * @var string Path prefix of the failure requests: the trigger follows it.
     */
    private const FAIL_PATH_PREFIX = '/__harness/fail/';

    /**
     * Builds the middleware. Required: the base implementation dispatches to this
     * method on the configured class, so not overriding it would recurse forever.
     *
     * @param array $attributes Associative array of attributes (unused).
     * @return self
     */
    public static function build(array $attributes): self
    {
        return new self();
    }

    /**
     * Emits the stray output selected by TENT_HARNESS_EMIT, then fires the
     * failure trigger the request asks for, when TENT_HARNESS_FAIL allows it.
     *
     * @param ProcessingRequest $request The request being processed.
     * @return ProcessingRequest The same request, untouched.
     */
    public function processRequest(ProcessingRequest $request): ProcessingRequest
    {
        foreach ($this->listFrom('TENT_HARNESS_EMIT') as $item) {
            if ($item === 'warning') {
                trigger_error('tent smoke warning', E_USER_WARNING);
            } elseif ($item === 'echo') {
                // Exactly 16 bytes: the log mode assertion depends on this length.
                echo "tent smoke echo\n";
            }
        }

        // The path carries no query string.
        $path = $request->requestPath();

        foreach ($this->listFrom('TENT_HARNESS_FAIL') as $trigger) {
            if ($path === self::FAIL_PATH_PREFIX . $trigger) {
                $this->fail($trigger);
            }
        }

        return $request;
    }

    /**
     * Reads a comma separated environment variable.
     *
     * @param string $name Name of the environment variable.
     * @return string[] The trimmed items: a single empty one when unset or empty.
     */
    private function listFrom(string $name): array
    {
        return array_map('trim', explode(',', (string) getenv($name)));
    }

    /**
     * Fails the current request as the trigger describes. Every known trigger
     * ends the request here; an unknown one does nothing.
     *
     * @param string $trigger Name of the failure trigger.
     * @return void
     * @throws \RuntimeException For the `exception` and `swallow` triggers.
     */
    private function fail(string $trigger): void
    {
        if ($trigger === 'exception') {
            throw new \RuntimeException(self::MARKER);
        } elseif ($trigger === 'error') {
            // The class is missing on purpose: PHP raises an uncaught Error.
            new \Harness\DoesNotExist();
        } elseif ($trigger === 'fatal') {
            $this->exceedTimeLimit();
        } elseif ($trigger === 'oom') {
            $this->exceedMemoryLimit();
        } elseif ($trigger === 'swallow') {
            // PHP resets the handler when the request ends.
            set_exception_handler(static function (\Throwable $e): void {
                echo self::MARKER, "\n";
            });
            throw new \RuntimeException(self::MARKER);
        } elseif ($trigger === 'exit') {
            echo self::MARKER, "\n";
            exit();
        }
    }

    /**
     * Runs into the execution time limit, lowered for the current request only.
     *
     * The loop is endless and burns CPU on purpose: on Linux max_execution_time
     * counts CPU time, so sleeping would never reach it.
     *
     * @return void
     */
    private function exceedTimeLimit(): void
    {
        set_time_limit(1);

        while (true) {
            // Ended by PHP's "Maximum execution time" fatal error.
        }
    }

    /**
     * Runs into the memory limit, lowered for the current request only to a
     * little above what it already uses.
     *
     * The loop is endless on purpose.
     *
     * @return void
     */
    private function exceedMemoryLimit(): void
    {
        ini_set('memory_limit', (string) (memory_get_usage(true) + 8 * 1024 * 1024));
        $data = '';

        while (true) {
            // Ended by PHP's "Allowed memory size" fatal error. The string is
            // never read: it only has to keep growing.
            // phpcs:ignore SlevomatCodingStandard.Variables.UnusedVariable
            $data .= str_repeat('x', 1024 * 1024);
        }
    }
}
