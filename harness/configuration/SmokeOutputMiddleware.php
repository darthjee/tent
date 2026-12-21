<?php

namespace Harness;

use Tent\Middlewares\Middleware;
use Tent\Models\ProcessingRequest;

/**
 * Emits stray output and fails requests on purpose, for the end-to-end harness
 * only.
 *
 * This middleware DELIBERATELY BREAKS the "every byte sent to the client goes
 * through the Response" contract (see docs/creating-middlewares/best-practices.md#output): it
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
 *
 * Two families of triggers send the head of a response (status PARTIAL_STATUS,
 * `Content-Type: text/plain` and PARTIAL_HEADER naming the family) BEFORE failing
 * like the trigger <kind> above, so that the failure happens once the headers are
 * already sent. Each is allowed by its own TENT_HARNESS_FAIL item:
 *
 * - `flush-<kind>`: sends the head with a bare flush(), which ignores the output
 *   buffers. No body is written, and whatever is printed afterwards stays in the
 *   buffers still open. <kind> is `exception`, `error`, `fatal`, `oom`, `swallow`
 *   or `exit`.
 * - `stream-<kind>`: ends every output buffer, deliberately taking away the one
 *   Tent guards the response with, then sends the head and PARTIAL_BODY to the
 *   client. <kind> is `exception`, `error`, `fatal` or `oom`: there is no
 *   `swallow` or `exit` variant, as the MARKER they print would reach the client.
 *
 * Any other `<family>-<kind>` name does nothing, and sends nothing.
 */
class SmokeOutputMiddleware extends Middleware
{
    /**
     * @var string Secret shaped payload which must never reach a guarded client.
     */
    public const MARKER = 'tent-harness-marker-5e1f';

    /**
     * @var string Harmless body which the `stream-` triggers send before failing.
     */
    public const PARTIAL_BODY = "tent harness partial body\n";

    /**
     * @var string Path prefix of the failure requests: the trigger follows it.
     */
    private const FAIL_PATH_PREFIX = '/__harness/fail/';

    /**
     * @var string Header naming the family of the trigger which sent the head.
     */
    private const PARTIAL_HEADER = 'X-Tent-Harness-Partial';

    /**
     * @var integer Status sent by the head: distinct from any answer of Tent's.
     */
    private const PARTIAL_STATUS = 203;

    /**
     * @var array<string, string[]> Failure kinds of each family sending a head.
     */
    private const PARTIAL_KINDS = [
        'flush' => ['exception', 'error', 'fatal', 'oom', 'swallow', 'exit'],
        'stream' => ['exception', 'error', 'fatal', 'oom'],
    ];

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
                $this->fire($trigger);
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
     * Fires an allowed trigger: a `<family>-<kind>` one sends the head its family
     * describes before failing like <kind>, any other one fails right away. An
     * unknown family, or a kind which the family does not list, does nothing: it
     * is checked before the output is touched.
     *
     * @param string $trigger Name of the trigger.
     * @return void
     * @throws \RuntimeException For the `exception` and `swallow` kinds.
     */
    private function fire(string $trigger): void
    {
        $parts = explode('-', $trigger, 2);

        if (count($parts) === 1) {
            $this->fail($trigger);
            return;
        }

        [$family, $kind] = $parts;

        if (!in_array($kind, self::PARTIAL_KINDS[$family] ?? [], true)) {
            return;
        }

        if ($family === 'stream') {
            $this->unwindBuffers();
            $this->sendHead($family);
            echo self::PARTIAL_BODY;
        } else {
            $this->sendHead($family);
        }

        // Pushes to the client what was sent so far, the head included.
        flush();
        $this->fail($kind);
    }

    /**
     * Ends every output buffer, Tent's guard buffer included, which drops what it
     * held.
     *
     * @return void
     */
    private function unwindBuffers(): void
    {
        while (ob_get_level() > 0) {
            // A non-removable buffer cannot be ended; stop instead of looping forever.
            if (!ob_end_flush()) {
                break;
            }
        }
    }

    /**
     * Sets the status and the headers of a partial response. They are sent by the
     * next flush() or unbuffered output.
     *
     * @param string $family Family of the trigger, sent as PARTIAL_HEADER.
     * @return void
     */
    private function sendHead(string $family): void
    {
        http_response_code(self::PARTIAL_STATUS);
        header('Content-Type: text/plain');
        header(self::PARTIAL_HEADER . ': ' . $family);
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
