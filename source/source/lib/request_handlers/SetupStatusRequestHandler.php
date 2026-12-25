<?php

namespace Tent\RequestHandlers;

use Tent\Models\RequestInterface;
use Tent\Models\Response;
use Tent\Service\ConfigurationLock;

/**
 * Handles `GET /api/setup/status`.
 *
 * Recomputes {@see ConfigurationLock}'s state live on every call (no caching)
 * and returns `200 {"configured": <bool>}`.
 *
 * Registered via the `'class'` handler escape hatch, only in the unconfigured
 * branch of `index.php`'s bootstrap, so it can never collide with a proxied
 * route once configured, and disappears entirely afterwards. Requires no
 * authentication: before the lock is claimed, this is the "first to arrive
 * configures it" setup window.
 */
final class SetupStatusRequestHandler extends RequestHandler
{
    /**
     * @var ConfigurationLock Decides whether Tent is already configured.
     */
    private ConfigurationLock $lock;

    /**
     * @param ConfigurationLock $lock Decides whether Tent is already configured.
     */
    public function __construct(ConfigurationLock $lock)
    {
        $this->lock = $lock;
    }

    /**
     * Builds a SetupStatusRequestHandler using named parameters.
     *
     * @param array $params Associative array with key 'configurationDir' (string),
     *                       the configuration directory `index.php` derives its
     *                       configuration paths from.
     * @return self
     */
    public static function build(array $params): self
    {
        return new self(new ConfigurationLock($params['configurationDir'] ?? ''));
    }

    /**
     * Returns the live configuration status as a JSON response.
     *
     * @param RequestInterface $request The incoming HTTP request.
     * @return Response
     */
    protected function processsRequest(RequestInterface $request): Response
    {
        return new Response([
            'httpCode' => 200,
            'headers' => ['Content-Type: application/json'],
            'body' => (string) json_encode(['configured' => $this->lock->isConfigured()]),
            'request' => $request,
        ]);
    }
}
