<?php

namespace Tent\Service;

use Tent\Log\Logger;
use Tent\Models\Response;

/**
 * Service for sending a Response to the client.
 *
 * Emits the HTTP status code, every header line and the body. Header lines are
 * emitted with `replace = false` so that repeated headers sharing the same name
 * (e.g. several `Set-Cookie` lines) all reach the client instead of the last one
 * overwriting the others.
 *
 * Once output has started, `http_response_code()` and `header()` fail, so the
 * status code and the headers can no longer reach the client. In that case they
 * are not emitted, a warning telling where the output started is logged and only
 * the body is sent. Header values are never logged.
 *
 * The header and status code emitters, as well as the headers-sent checker, are
 * injectable so what gets emitted can be observed in tests, where PHP's
 * `header()` has no visible effect.
 */
class ResponseSender
{
    /**
     * @var callable Callable receiving `(string $line, bool $replace)` that emits a header.
     */
    private $headerEmitter;

    /**
     * @var callable Callable receiving `(int $code)` that emits the HTTP status code.
     */
    private $statusEmitter;

    /**
     * @var callable Callable receiving no argument that returns `array{0: bool, 1: string, 2: int}`:
     *               whether the headers were sent, and the file and line where output started.
     */
    private $headersSentChecker;

    /**
     * Constructs a ResponseSender instance.
     *
     * @param callable|null $headerEmitter      Callable receiving `(string $line, bool $replace)`.
     *                                          Defaults to PHP's `header()`.
     * @param callable|null $statusEmitter      Callable receiving `(int $code)`.
     *                                          Defaults to PHP's `http_response_code()`.
     * @param callable|null $headersSentChecker Callable receiving no argument and returning
     *                                          `array{0: bool, 1: string, 2: int}` (sent, file, line).
     *                                          Defaults to PHP's `headers_sent()`.
     */
    public function __construct(
        ?callable $headerEmitter = null,
        ?callable $statusEmitter = null,
        ?callable $headersSentChecker = null
    ) {
        $this->headerEmitter = $headerEmitter ?? function (string $line, bool $replace): void {
            header($line, $replace);
        };
        $this->statusEmitter = $statusEmitter ?? function (int $code): void {
            http_response_code($code);
        };
        $this->headersSentChecker = $headersSentChecker ?? function (): array {
            $file = '';
            $line = 0;
            $sent = headers_sent($file, $line);

            return [$sent, (string) $file, (int) $line];
        };
    }

    /**
     * Sends the response status code, headers and body to the client.
     *
     * When the headers were already sent, only the body is sent and a warning is logged.
     *
     * @param Response $response The response to send.
     * @return void
     */
    public function send(Response $response): void
    {
        $code = $response->httpCode();
        if ($code < 100 || $code > 599) {
            $code = 500;
        }

        [$sent, $file, $line] = ($this->headersSentChecker)();
        if ($sent) {
            $this->reportHeadersSent($file, $line, $code, count($response->headers()));
        } else {
            $this->emitHead($code, $response->headers());
        }
        echo $response->body();
    }

    /**
     * Emits the status code and every header line.
     *
     * @param integer $code    The HTTP status code.
     * @param array   $headers The header lines.
     * @return void
     */
    private function emitHead(int $code, array $headers): void
    {
        ($this->statusEmitter)($code);
        foreach ($headers as $header) {
            ($this->headerEmitter)($header, false);
        }
    }

    /**
     * Logs that the status code and the headers were dropped because output had already started.
     *
     * @param string  $file        File where output started, empty when unknown.
     * @param integer $line        Line where output started.
     * @param integer $code        The dropped HTTP status code.
     * @param integer $headerCount Number of dropped header lines.
     * @return void
     */
    private function reportHeadersSent(string $file, int $line, int $code, int $headerCount): void
    {
        $location = $file === '' ? 'unknown location' : $this->escape($file) . ':' . $line;

        Logger::warn(
            "ResponseSender headers already sent (output started at {$location}); "
                . "status {$code} and {$headerCount} headers dropped"
        );
    }

    /**
     * Escapes control characters, so that a value cannot forge extra log lines.
     *
     * Mirrors OutputGuard's escaping, which cannot be shared without giving the
     * guard a dependency at load time.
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
