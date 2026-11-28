<?php

namespace Harness;

use Tent\Middlewares\Middleware;
use Tent\Models\ProcessingRequest;

/**
 * Emits stray output on purpose, for the end-to-end harness only.
 *
 * This middleware DELIBERATELY BREAKS the "every byte sent to the client goes
 * through the Response" contract (see docs/creating-middlewares.md#output): it
 * prints and raises PHP diagnostics before the response is sent, which is the
 * failure the harness proves Tent's defences against.
 *
 * It must never be placed in an image build context (`source/` or
 * `dockerfiles/tent/`): it is only mounted into the harness containers.
 *
 * TENT_HARNESS_EMIT selects what is emitted: a comma separated list of
 * `warning` and `echo`, handled in order. Unset, empty and unknown items emit
 * nothing.
 */
class SmokeOutputMiddleware extends Middleware
{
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
     * Emits the stray output selected by TENT_HARNESS_EMIT.
     *
     * @param ProcessingRequest $request The request being processed.
     * @return ProcessingRequest The same request, untouched.
     */
    public function processRequest(ProcessingRequest $request): ProcessingRequest
    {
        $items = array_map('trim', explode(',', (string) getenv('TENT_HARNESS_EMIT')));

        foreach ($items as $item) {
            if ($item === 'warning') {
                trigger_error('tent smoke warning', E_USER_WARNING);
            } elseif ($item === 'echo') {
                // Exactly 16 bytes: the log mode assertion depends on this length.
                echo "tent smoke echo\n";
            }
        }

        return $request;
    }
}
