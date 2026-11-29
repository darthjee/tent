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
 * In modes log and discard it also prepares the failure path: it turns
 * `display_errors` off, so that error texts never reach the client, turns
 * `log_errors` on when it was off, so that diagnostics are not lost, and
 * registers a shutdown handler. The failure response itself is delegated to
 * ServerErrorResponder: the guard never touches the status code or the headers.
 *
 * This file is required before `loader.php`, therefore it must not depend on any
 * other class at load time. ServerErrorResponder must be required before a guard
 * is constructed. Logger is only used when it is already loaded; until then, log
 * lines go to the fallback sink.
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
     * @var int Number of bytes held back so the failure path has memory left after running out of it.
     */
    private const RESERVE_BYTES = 32768;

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
     * @var string|null Memory reserved by start() for the failure path.
     */
    private ?string $reserve = null;

    /**
     * @var callable Callable receiving `(callable $handler)` that registers a shutdown function.
     */
    private $shutdownRegistrar;

    /**
     * @var callable Callable receiving `(string $name)` that reads an ini directive.
     */
    private $iniGet;

    /**
     * @var callable Callable receiving `(string $name, string $value)` that sets an ini directive.
     */
    private $iniSet;

    /**
     * @var callable Callable receiving no argument that tells whether the headers were sent.
     */
    private $headersSent;

    /**
     * @var ServerErrorResponder Service emitting the response of a failed request.
     */
    private ServerErrorResponder $responder;

    /**
     * @var callable Callable receiving no argument that tells whether Logger is loaded.
     */
    private $loggerAvailable;

    /**
     * @var callable Callable receiving `(string $line)` that logs while Logger is not loaded.
     */
    private $fallbackLog;

    /**
     * Constructs an OutputGuard.
     *
     * Every side effect is injectable, so that it can be observed in tests
     * without changing the running PHP process.
     *
     * @param string                    $mode              One of the MODE_* constants.
     * @param string|null               $invalidValue      Unrecognised configuration value to be
     *                                                     reported by discard().
     * @param callable|null             $shutdownRegistrar Callable receiving `(callable $handler)`.
     *                                                     Defaults to `register_shutdown_function()`.
     * @param callable|null             $iniGet            Callable receiving `(string $name)`.
     *                                                     Defaults to `ini_get()`.
     * @param callable|null             $iniSet            Callable receiving `(string $name, string $value)`.
     *                                                     Defaults to `ini_set()`.
     * @param callable|null             $headersSent       Callable receiving no argument.
     *                                                     Defaults to `headers_sent()`.
     * @param ServerErrorResponder|null $responder         Emits the response of a failed request.
     * @param callable|null             $loggerAvailable   Callable receiving no argument. Defaults to
     *                                                     checking whether Logger is loaded.
     * @param callable|null             $fallbackLog       Callable receiving `(string $line)`.
     *                                                     Defaults to `error_log()`.
     */
    public function __construct(
        string $mode = self::MODE_DISCARD,
        ?string $invalidValue = null,
        ?callable $shutdownRegistrar = null,
        ?callable $iniGet = null,
        ?callable $iniSet = null,
        ?callable $headersSent = null,
        ?ServerErrorResponder $responder = null,
        ?callable $loggerAvailable = null,
        ?callable $fallbackLog = null
    ) {
        $this->mode = $mode;
        $this->invalidValue = $invalidValue;
        $this->shutdownRegistrar = $shutdownRegistrar ?? 'register_shutdown_function';
        $this->iniGet = $iniGet ?? 'ini_get';
        $this->iniSet = $iniSet ?? 'ini_set';
        $this->headersSent = $headersSent ?? 'headers_sent';
        $this->responder = $responder ?? new ServerErrorResponder();
        $this->loggerAvailable = $loggerAvailable ?? static function (): bool {
            return class_exists(Logger::class, false);
        };
        $this->fallbackLog = $fallbackLog ?? 'error_log';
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
     * Turns error display off and error logging on, records the current buffering
     * level, opens the guard's own buffer and registers the shutdown handler.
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

        ($this->iniSet)('display_errors', '0');
        if (!filter_var(($this->iniGet)('log_errors'), FILTER_VALIDATE_BOOLEAN)) {
            ($this->iniSet)('log_errors', '1');
        }

        $this->reserve = str_repeat(' ', self::RESERVE_BYTES);
        $this->baseLevel = ob_get_level();
        ob_start([$this, 'capture'], self::CHUNK_SIZE);
        $this->started = true;
        ($this->shutdownRegistrar)(fn () => $this->handleShutdown(error_get_last()));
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
     * Shutdown handler registered by start().
     *
     * @param array|null $lastError Result of `error_get_last()`.
     * @return void
     */
    public function handleShutdown(?array $lastError): void
    {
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

        $this->log(
            'warn',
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

        $this->log(
            'warn',
            "OutputGuard discarded {$this->discardedBytes} bytes of stray output before the response was sent"
        );
        $this->log('debug', 'OutputGuard stray output excerpt: ' . $this->escape($this->excerpt) . $suffix);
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

        $this->log('warn', "unknown TENT_OUTPUT_GUARD value '{$value}', using discard");
    }

    /**
     * Writes a line through Logger, or through the fallback sink while Logger is not loaded.
     *
     * @param string $level   One of 'warn', 'debug' or 'error'.
     * @param string $message The message to log.
     * @return void
     */
    private function log(string $level, string $message): void
    {
        if (($this->loggerAvailable)()) {
            Logger::{$level}($message);
            return;
        }

        ($this->fallbackLog)('[' . strtoupper($level) . '] ' . $message);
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
