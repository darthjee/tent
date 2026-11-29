<?php

namespace Tent\Models;

use Tent\Common\SimpleModel;

/**
 * Represents an HTTP response returned by a RequestHandler or the application.
 *
 * Contains the response body, HTTP status code, and header lines.
 *
 * Usage:
 *   $response = new Response([
 *     'body' => 'some body',
 *     'httpCode' => 200,
 *     'headerLines' => ['Content-Type: text/html']
 *   ]);
 */
class Response extends SimpleModel
{
    /**
     * Default values for response attributes.
     */
    protected const DEFAULT_ATTRIBUTES = [
        'body' => '',
        'httpCode' => 200,
        'headers' => [],
        'request' => null
    ];

    /**
     * @var string Response body content
     */
    protected string $body;

    /**
     * @var int HTTP status code (e.g., 200, 404)
     */
    protected int $httpCode;

    /**
     * @var array List of HTTP header lines (e.g., ['Content-Type: text/html'])
     */
    protected array $headers;

    /**
     * @var RequestInterface|null The original request associated with this response (optional).
     */
    protected ?RequestInterface $request;

    /**
     * Returns the response body content.
     *
     * @return string
     */
    public function body(): string
    {
        return $this->body;
    }

    /**
     * Returns the HTTP status code.
     *
     * @return integer
     */
    public function httpCode(): int
    {
        return $this->httpCode;
    }

    /**
     * Returns the list of HTTP header lines.
     *
     * @return array
     */
    public function headers(): array
    {
        return $this->headers;
    }

    /**
     * Returns the original request associated with this response, if any.
     *
     * @return RequestInterface
     */
    public function request(): RequestInterface
    {
        if ($this->request === null) {
            return new Request();
        }
        return $this->request;
    }

    /**
     * Checks whether the HTTP status code represents a successful response (2xx).
     *
     * @return boolean
     */
    public function isSuccessful(): bool
    {
        return $this->httpCode >= 200 && $this->httpCode < 300;
    }

    /**
     * Checks whether the response represents a gateway timeout (504).
     *
     * @return boolean
     */
    public function isTimeout(): bool
    {
        return $this->httpCode() === 504;
    }

    /**
     * Sets the response body content.
     *
     * @param string $body The new resposne body content.
     * @return string
     */
    public function setBody(string $body): string
    {
        return $this->body = $body;
    }

    /**
     * Sets the HTTP status code.
     *
     * @param integer $httpCode The new HTTP status code.
     * @return integer
     */
    public function setHttpCode(int $httpCode): int
    {
        return $this->httpCode = $httpCode;
    }

    /**
     * Sets the list of HTTP header lines.
     *
     * @param array $headers The new list of HTTP header lines.
     * @return array
     */
    public function setHeaders(array $headers): array
    {
        return $this->headers = $headers;
    }

    /**
     * Sets a single HTTP header, replacing any existing line with the same name.
     *
     * Every header line whose name (the trimmed text before the first ':') matches
     * the given name, case-insensitively, is removed, and a single 'Name: value'
     * line is appended, keeping the capitalization given by the caller. Other lines,
     * including those without a ':', are kept in their original order and the list
     * is re-indexed.
     *
     * Because all matching lines are replaced, repeated headers such as Set-Cookie
     * collapse to a single line. To append another line instead, use setHeaders():
     *   $response->setHeaders([...$response->headers(), 'Set-Cookie: a=b']);
     *
     * CR and LF characters are stripped from both the name and the value, so neither
     * can be used to inject additional header lines.
     *
     * @param string $name  The header name.
     * @param string $value The header value.
     *
     * @throws \InvalidArgumentException When the header name is empty.
     *
     * @return string The sanitized header value that was set.
     */
    public function setHeader(string $name, string $value): string
    {
        $name = str_replace(["\r", "\n"], '', $name);
        $value = str_replace(["\r", "\n"], '', $value);

        if (trim($name) === '') {
            throw new \InvalidArgumentException('Header name must not be empty');
        }

        $kept = array_filter($this->headers, function ($line) use ($name) {
            if (strpos($line, ':') === false) {
                return true;
            }
            [$lineName] = explode(':', $line, 2);
            return strcasecmp(trim($lineName), trim($name)) !== 0;
        });

        $kept[] = "$name: $value";
        $this->headers = array_values($kept);

        return $value;
    }
}
