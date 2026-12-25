<?php

namespace Tent\Service;

use InvalidArgumentException;
use Tent\Log\Logger;
use Tent\Matchers\RequestMatcher;
use Tent\Models\Rule;

/**
 * Checks that declarative rules can be built, without registering any of them.
 *
 * Handlers, middlewares and matchers are all built lazily when a configuration
 * is loaded, so this builds each of them eagerly, the same way the request
 * processing eventually would.
 */
final class RuleBuildValidator
{
    /**
     * @var string Message reported for errors whose own message is not exposed.
     */
    private const GENERIC_MESSAGE = 'rule could not be built';

    /**
     * Tries to build every rule, reporting the ones which fail.
     *
     * @param array $rules Rule params arrays, as accepted by {@see Rule::build()}.
     * @return array<int, array{rule: int, message: string}> One entry per failing rule,
     *                                                       where 'rule' is its zero-based
     *                                                       position. Empty when all build.
     */
    public function validate(array $rules): array
    {
        $failures = [];

        foreach (array_values($rules) as $index => $rule) {
            $message = $this->failureMessage($rule);

            if ($message !== null) {
                $failures[] = ['rule' => $index, 'message' => $message];
            }
        }

        return $failures;
    }

    /**
     * Builds a single rule, returning why it cannot be built.
     *
     * Only `InvalidArgumentException` messages are exposed: any other error is
     * logged and reported with a generic message.
     *
     * @param array $rule Rule params array.
     * @return string|null The failure message, or null when the rule builds.
     */
    private function failureMessage(array $rule): ?string
    {
        try {
            Rule::build($rule)->handler();
            RequestMatcher::buildMatchers($rule['matchers'] ?? []);
        } catch (InvalidArgumentException $exception) {
            return $exception->getMessage() ?: self::GENERIC_MESSAGE;
        } catch (\Throwable $error) {
            Logger::warn('Rule could not be built: ' . $error->getMessage());

            return self::GENERIC_MESSAGE;
        }

        return null;
    }
}
