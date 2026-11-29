<?php

namespace Tent\Service;

/**
 * Service for answering a failed request with a synthetic 500 Internal Server Error.
 *
 * Drops every queued header, then emits the status code, the headers and a plain
 * text body that carries no detail about the failure. `Cache-Control: no-store`
 * keeps clients and intermediate caches from storing the error.
 *
 * The header remover and the status code and header emitters are injectable so
 * what gets emitted can be observed in tests, where PHP's `header()` has no
 * visible effect and `http_response_code()` fails once output has started.
 *
 * This file is required before `loader.php`, therefore it must not depend on any
 * other class. It may run right after an out of memory error, so it only uses
 * literal strings and creates no further objects while responding.
 */
final class ServerErrorResponder
{
    /**
     * @var string Body of the response.
     */
    public const BODY = 'Internal Server Error';

    /**
     * @var string Header line declaring the content type of the response.
     */
    public const CONTENT_TYPE_HEADER = 'Content-Type: text/plain';

    /**
     * @var string Header line forbidding the response to be stored.
     */
    public const CACHE_CONTROL_HEADER = 'Cache-Control: no-store';

    /**
     * @var callable Callable receiving no argument that drops every queued header.
     */
    private $headerRemover;

    /**
     * @var callable Callable receiving `(int $code)` that emits the HTTP status code.
     */
    private $statusEmitter;

    /**
     * @var callable Callable receiving `(string $line)` that emits a header.
     */
    private $headerEmitter;

    /**
     * Constructs a ServerErrorResponder instance.
     *
     * @param callable|null $headerRemover Callable receiving no argument.
     *                                     Defaults to PHP's `header_remove()`.
     * @param callable|null $statusEmitter Callable receiving `(int $code)`.
     *                                     Defaults to PHP's `http_response_code()`, after
     *                                     replacing the status line with the 500 one.
     * @param callable|null $headerEmitter Callable receiving `(string $line)`.
     *                                     Defaults to PHP's `header()`.
     */
    public function __construct(
        ?callable $headerRemover = null,
        ?callable $statusEmitter = null,
        ?callable $headerEmitter = null
    ) {
        $this->headerRemover = $headerRemover ?? static function (): void {
            header_remove();
        };
        $this->statusEmitter = $statusEmitter ?? static function (int $code): void {
            // A status line set through header('HTTP/...') survives header_remove()
            // and wins over http_response_code(), so it has to be replaced.
            header('HTTP/1.1 500 Internal Server Error');
            http_response_code($code);
        };
        $this->headerEmitter = $headerEmitter ?? static function (string $line): void {
            header($line);
        };
    }

    /**
     * Sends the 500 status code, headers and body to the client.
     *
     * Must only be called while the headers have not been sent yet.
     *
     * @return void
     */
    public function respond(): void
    {
        ($this->headerRemover)();
        ($this->statusEmitter)(500);
        ($this->headerEmitter)(self::CONTENT_TYPE_HEADER);
        ($this->headerEmitter)(self::CACHE_CONTROL_HEADER);
        echo self::BODY;
    }
}
