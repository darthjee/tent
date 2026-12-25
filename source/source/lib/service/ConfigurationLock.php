<?php

namespace Tent\Service;

use Tent\Log\Logger;
use Tent\Utils\FileUtils;

/**
 * Decides, on every request, whether Tent is already configured.
 *
 * Checks, in order:
 *   1. The explicit lock marker (`.configured`) exists. Its presence alone is
 *      authoritative; its content is never parsed to make the decision.
 *   2. The marker is absent, but the legacy `configure.php` exists and is
 *      non-empty (a pre-existing install from before the first-run
 *      configuration epic). Treated as already configured, and the lock
 *      marker is written automatically, once, with method "backfill". A
 *      failed write is retried on the next call.
 *   3. Neither found: genuinely unconfigured.
 *
 * Both files are kept in the configuration directory given to the
 * constructor — `source/configuration/` relative to `source/source/index.php`'s
 * `__DIR__`, never `docker_volumes/configuration/` (that is only the local
 * dev Compose bind-mount target for the same in-container path).
 */
final class ConfigurationLock
{
    /**
     * @var string Method recorded in the lock marker when written by a
     *             successful `POST /api/setup/configure`.
     */
    public const METHOD_SETUP_WIZARD = 'setup-wizard';

    /**
     * @var string Method recorded in the lock marker when written automatically
     *             by the backward-compat backfill.
     */
    public const METHOD_BACKFILL = 'backfill';

    /**
     * @var string Filename of the lock marker, inside the configuration directory.
     */
    private const LOCK_MARKER_FILENAME = '.configured';

    /**
     * @var string Filename of the legacy configuration file, inside the configuration directory.
     */
    private const LEGACY_CONFIG_FILENAME = 'configure.php';

    /**
     * @var string Full path of the lock marker file.
     */
    private string $lockMarkerPath;

    /**
     * @var string Full path of the legacy configuration file.
     */
    private string $legacyConfigPath;

    /**
     * Constructs a ConfigurationLock keyed off the given configuration directory.
     *
     * @param string $configurationDir Path of the configuration directory
     *                                 (e.g. `__DIR__ . '/configuration'` from `index.php`).
     */
    public function __construct(string $configurationDir)
    {
        $this->lockMarkerPath = FileUtils::getFullPath($configurationDir, self::LOCK_MARKER_FILENAME);
        $this->legacyConfigPath = FileUtils::getFullPath($configurationDir, self::LEGACY_CONFIG_FILENAME);
    }

    /**
     * Returns the full path of the lock marker file.
     *
     * Exposed so that the setup endpoint can claim the lock itself (see
     * `Tent\RequestHandlers\SetupConfigureRequestHandler`), the actual race
     * decision point.
     *
     * @return string
     */
    public function lockMarkerPath(): string
    {
        return $this->lockMarkerPath;
    }

    /**
     * Tells whether Tent is already configured, performing the backward-compat
     * backfill (and writing the lock marker) the first time it applies.
     *
     * @return boolean
     */
    public function isConfigured(): bool
    {
        if (file_exists($this->lockMarkerPath)) {
            return true;
        }

        if (file_exists($this->legacyConfigPath) && filesize($this->legacyConfigPath) > 0) {
            $this->writeMarker(self::METHOD_BACKFILL);
            return true;
        }

        return false;
    }

    /**
     * Writes the lock marker's JSON body, kept for observability only.
     *
     * @param string $method One of the METHOD_* constants.
     * A failure is only logged at `debug` level, as read-only configuration
     * mounts are supported and would otherwise flood the logs.
     *
     * @return void
     */
    private function writeMarker(string $method): void
    {
        $configuredAt = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->format(\DateTimeInterface::ATOM);

        $body = json_encode([
            'configuredAt' => $configuredAt,
            'method' => $method,
        ]);

        if (!FileUtils::writeAtomically($this->lockMarkerPath, (string) $body)) {
            Logger::debug('Could not write the configuration lock marker ' . $this->lockMarkerPath);
        }
    }
}
