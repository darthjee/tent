<?php

namespace Tent\RequestHandlers;

use Tent\Models\RequestInterface;
use Tent\Models\Response;
use Tent\Service\ConfigurationLock;
use Tent\Utils\FileUtils;

/**
 * Handles `POST /api/setup/configure`.
 *
 * Validates and persists the submitted configuration, implementing the
 * atomic write/concurrency contract:
 *
 *   1. The request body is validated first, before the lock is touched. A
 *      malformed body (missing/invalid fields) returns
 *      `400 {"error": "invalid_configuration"}` and never attempts to claim
 *      the lock.
 *   2. `fopen($lockMarkerPath, 'x')` (`O_CREAT|O_EXCL`) is attempted — atomic
 *      at the filesystem level, no `flock()` needed.
 *      - Losing the race (the file already exists): returns
 *        `409 {"error": "already_configured"}` without touching
 *        `configuration.json` at all.
 *      - Winning the race: `configuration.json` is written via
 *        write-to-temp-file-then-rename() (atomic replace, see
 *        {@see FileUtils::writeAtomically()}), and only after that succeeds,
 *        the lock marker file's JSON body is finalized (`configuredAt` /
 *        `method: "setup-wizard"`) and `200 {"configured": true}` is returned.
 *
 * Registered via the `'class'` handler escape hatch, only in the unconfigured
 * branch of `index.php`'s bootstrap, so it can never collide with a proxied
 * route once configured, and disappears entirely afterwards. Requires no
 * authentication: before the lock is claimed, this is the "first to arrive
 * configures it" setup window.
 */
final class SetupConfigureRequestHandler extends RequestHandler
{
    /**
     * @var string Filename of the configuration file, inside the configuration directory.
     */
    private const CONFIGURATION_FILENAME = 'configuration.json';

    /**
     * @var ConfigurationLock Decides whether Tent is already configured, and
     *                        exposes the lock marker's path.
     */
    private ConfigurationLock $lock;

    /**
     * @var string Full path of the `configuration.json` file to write.
     */
    private string $configurationFilePath;

    /**
     * @param ConfigurationLock $lock                  Decides whether Tent is already
     *                                                  configured, and exposes the lock
     *                                                  marker's path.
     * @param string            $configurationFilePath Full path of the `configuration.json`
     *                                                 file to write.
     */
    public function __construct(ConfigurationLock $lock, string $configurationFilePath)
    {
        $this->lock = $lock;
        $this->configurationFilePath = $configurationFilePath;
    }

    /**
     * Builds a SetupConfigureRequestHandler using named parameters.
     *
     * @param array $params Associative array with key 'configurationDir' (string),
     *                       the configuration directory `index.php` derives its
     *                       configuration paths from.
     * @return self
     */
    public static function build(array $params): self
    {
        $configurationDir = $params['configurationDir'] ?? '';

        return new self(
            new ConfigurationLock($configurationDir),
            FileUtils::getFullPath($configurationDir, self::CONFIGURATION_FILENAME)
        );
    }

    /**
     * Validates, then persists, the submitted configuration.
     *
     * @param RequestInterface $request The incoming HTTP request.
     * @return Response
     */
    protected function processsRequest(RequestInterface $request): Response
    {
        $decoded = json_decode((string) $request->body(), true);

        if (!$this->isValidConfiguration($decoded)) {
            return $this->jsonResponse($request, 400, ['error' => 'invalid_configuration']);
        }

        $lockHandle = @fopen($this->lock->lockMarkerPath(), 'x');
        if ($lockHandle === false) {
            return $this->jsonResponse($request, 409, ['error' => 'already_configured']);
        }
        fclose($lockHandle);

        FileUtils::writeAtomically($this->configurationFilePath, (string) json_encode($decoded));
        $this->finalizeLockMarker();

        return $this->jsonResponse($request, 200, ['configured' => true]);
    }

    /**
     * Checks that the decoded request body is shaped like `{"rules": [...]}`,
     * where each entry has a 'handler' array carrying a 'type' or 'class' key
     * (the same shape {@see \Tent\Configuration::buildRule()} accepts).
     *
     * @param mixed $decoded Result of decoding the request body as JSON.
     * @return boolean
     */
    private function isValidConfiguration(mixed $decoded): bool
    {
        if (!is_array($decoded) || !isset($decoded['rules']) || !is_array($decoded['rules'])) {
            return false;
        }

        foreach ($decoded['rules'] as $rule) {
            if (!$this->isValidRule($rule)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Checks that a single entry of the 'rules' array is shaped like a valid
     * handler params array.
     *
     * @param mixed $rule One entry of the decoded 'rules' array.
     * @return boolean
     */
    private function isValidRule(mixed $rule): bool
    {
        if (!is_array($rule) || !isset($rule['handler']) || !is_array($rule['handler'])) {
            return false;
        }

        return isset($rule['handler']['type']) || isset($rule['handler']['class']);
    }

    /**
     * Writes the lock marker's final JSON body, marking the lock as claimed
     * by a successful setup.
     *
     * @return void
     */
    private function finalizeLockMarker(): void
    {
        $configuredAt = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->format(\DateTimeInterface::ATOM);

        $body = json_encode([
            'configuredAt' => $configuredAt,
            'method' => ConfigurationLock::METHOD_SETUP_WIZARD,
        ]);

        FileUtils::writeAtomically($this->lock->lockMarkerPath(), (string) $body);
    }

    /**
     * Builds a JSON Response.
     *
     * @param RequestInterface $request  The incoming HTTP request.
     * @param integer          $httpCode The HTTP status code.
     * @param array            $payload  The payload to encode as the response body.
     * @return Response
     */
    private function jsonResponse(RequestInterface $request, int $httpCode, array $payload): Response
    {
        return new Response([
            'httpCode' => $httpCode,
            'headers' => ['Content-Type: application/json'],
            'body' => (string) json_encode($payload),
            'request' => $request,
        ]);
    }
}
