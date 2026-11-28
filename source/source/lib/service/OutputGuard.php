<?php

namespace Tent\Service;

use Tent\Log\Logger;

/**
 * Guards the response against output printed before ResponseSender emits the
 * status code and the headers.
 *
 * The guard opens its own output buffer, whose callback drops everything it
 * receives, so that warnings, BOMs or stray `echo`s never reach the client
 * ahead of the headers. Only the number of discarded bytes and a short excerpt
 * of the content are kept, which bounds the memory used whatever the volume.
 *
 * This file is required before `loader.php`, therefore it must not depend on any
 * other class at load time. Logger is only used from discard(), which runs after
 * the loader.
 */
final class OutputGuard
{
    /**
     * @var string Mode in which no buffer is opened.
     */
    public const MODE_OFF = 'off';

    /**
     * @var string Mode in which stray output is discarded and reported to the log.
     */
    public const MODE_LOG = 'log';

    /**
     * @var string Mode in which stray output is discarded silently.
     */
    public const MODE_DISCARD = 'discard';

    /**
     * @var int Chunk size handed to ob_start(): the callback receives output in pieces of this size.
     */
    private const CHUNK_SIZE = 4096;

    /**
     * @var int Maximum number of bytes kept for a log excerpt.
     */
    private const EXCERPT_BYTES = 200;

    /**
     * @var string One of the MODE_* constants.
     */
    private string $mode;

    /**
     * @var string|null Unrecognised configuration value still to be reported, if any.
     */
    private ?string $invalidValue;

    /**
     * @var bool Whether the guard has opened its buffer.
     */
    private bool $started = false;

    /**
     * @var bool Whether the guard has already discarded its buffer.
     */
    private bool $closed = false;

    /**
     * @var int Output buffering level found before the guard opened its buffer.
     */
    private int $baseLevel = 0;

    /**
     * @var int Number of stray bytes received by the output callback.
     */
    private int $discardedBytes = 0;

    /**
     * @var string First bytes of the stray output.
     */
    private string $excerpt = '';

    /**
     * Constructs an OutputGuard.
     *
     * @param string      $mode         One of the MODE_* constants.
     * @param string|null $invalidValue Unrecognised configuration value to be reported by discard().
     */
    public function __construct(string $mode = self::MODE_DISCARD, ?string $invalidValue = null)
    {
        $this->mode = $mode;
        $this->invalidValue = $invalidValue;
    }

    /**
     * Builds a guard from the TENT_OUTPUT_GUARD environment variable.
     *
     * An unset or blank value means discard. An unknown value also falls back to
     * discard, and is kept so that discard() can report it.
     *
     * @return self
     */
    public static function fromEnvironment(): self
    {
        $raw = getenv('TENT_OUTPUT_GUARD');

        if ($raw === false || trim($raw) === '') {
            return new self(self::MODE_DISCARD);
        }

        $mode = strtolower(trim($raw));

        if (in_array($mode, [self::MODE_OFF, self::MODE_LOG, self::MODE_DISCARD], true)) {
            return new self($mode);
        }

        return new self(self::MODE_DISCARD, $raw);
    }

    /**
     * Records the current buffering level and opens the guard's own buffer.
     *
     * Does nothing in mode off or when already started.
     *
     * @return void
     */
    public function start(): void
    {
        if ($this->mode === self::MODE_OFF || $this->started) {
            return;
        }

        $this->baseLevel = ob_get_level();
        ob_start([$this, 'capture'], self::CHUNK_SIZE);
        $this->started = true;
    }

    /**
     * Output callback of the guard's buffer: counts the bytes, keeps the first
     * ones as the log excerpt and drops everything.
     *
     * PHP forbids output from within an output handler, so this method must not
     * call any ob_* function, print or log.
     *
     * @param string  $chunk Piece of output handed over by PHP.
     * @param integer $phase Bitmask of PHP_OUTPUT_HANDLER_* flags.
     * @return string Always an empty string, so that nothing reaches the client.
     */
    public function capture(string $chunk, int $phase): string
    {
        $this->discardedBytes += strlen($chunk);

        $remaining = self::EXCERPT_BYTES - strlen($this->excerpt);
        if ($remaining > 0) {
            $this->excerpt .= substr($chunk, 0, $remaining);
        }

        return '';
    }

    /**
     * Unwinds every buffer down to the base level and drops the content.
     *
     * Safe to call more than once: only the first call touches the buffers.
     *
     * @return void
     */
    public function discard(): void
    {
        if ($this->started && !$this->closed) {
            $this->closed = true;
            $this->closeBuffers();
        }

        $this->reportInvalidValue();
    }

    /**
     * Closes the guard's buffer, along with any buffer opened above it.
     *
     * @return void
     */
    private function closeBuffers(): void
    {
        if (ob_get_level() <= $this->baseLevel) {
            $this->reportEarlyClose();
            return;
        }

        while (ob_get_level() > $this->baseLevel + 1) {
            // A non-removable buffer cannot be unwound; stop instead of looping forever.
            if (!ob_end_flush()) {
                break;
            }
        }

        ob_end_clean();
        $this->reportDiscarded();
    }

    /**
     * Logs, in mode log, that the guard's buffer was closed by someone else.
     *
     * @return void
     */
    private function reportEarlyClose(): void
    {
        if ($this->mode !== self::MODE_LOG) {
            return;
        }

        Logger::warn(
            'OutputGuard buffer was closed before the response was sent; stray output may have reached the client'
        );
    }

    /**
     * Logs, in mode log, how much stray output was discarded and an excerpt of it.
     *
     * The excerpt may hold sensitive data, therefore it is only logged at debug level.
     *
     * @return void
     */
    private function reportDiscarded(): void
    {
        if ($this->mode !== self::MODE_LOG || $this->discardedBytes === 0) {
            return;
        }

        $suffix = $this->discardedBytes > self::EXCERPT_BYTES ? '…(truncated)' : '';

        Logger::warn(
            "OutputGuard discarded {$this->discardedBytes} bytes of stray output before the response was sent"
        );
        Logger::debug('OutputGuard stray output excerpt: ' . $this->escape($this->excerpt) . $suffix);
    }

    /**
     * Logs, only once, the unrecognised configuration value.
     *
     * @return void
     */
    private function reportInvalidValue(): void
    {
        if ($this->invalidValue === null) {
            return;
        }

        $value = $this->escape(substr($this->invalidValue, 0, self::EXCERPT_BYTES));
        $this->invalidValue = null;

        Logger::warn("unknown TENT_OUTPUT_GUARD value '{$value}', using discard");
    }

    /**
     * Escapes control characters, so that a value cannot forge extra log lines.
     *
     * @param string $raw The bytes to escape.
     * @return string
     */
    private function escape(string $raw): string
    {
        return preg_replace_callback(
            '/[\x00-\x1F\x7F]/',
            static function (array $match): string {
                $named = ["\n" => '\n', "\r" => '\r', "\t" => '\t'];

                return $named[$match[0]] ?? sprintf('\x%02X', ord($match[0]));
            },
            $raw
        );
    }
}
