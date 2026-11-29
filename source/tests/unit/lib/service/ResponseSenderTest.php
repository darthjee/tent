<?php

namespace Tent\Tests\Service;

require_once __DIR__ . '/../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Log\Logger;
use Tent\Log\LoggerInstance;
use Tent\Models\Response;
use Tent\Service\ResponseSender;
use Tent\Tests\Support\Log\CapturingLoggerInstance;

class ResponseSenderTest extends TestCase
{
    private array $emitted;
    private array $statuses;
    private ResponseSender $sender;
    private CapturingLoggerInstance $logger;

    protected function setUp(): void
    {
        $this->emitted = [];
        $this->statuses = [];
        $this->logger = new CapturingLoggerInstance();
        Logger::setInstance($this->logger);
        $this->sender = $this->buildSender(false, '', 0);
    }

    protected function tearDown(): void
    {
        Logger::setInstance(new LoggerInstance());
    }

    public function testSendEmitsEveryHeaderWithoutReplacing()
    {
        $headers = [
            'Content-Type: application/json',
            'Set-Cookie: access_token=abc; HttpOnly',
            'Set-Cookie: refresh_token=def; HttpOnly',
            'Set-Cookie: logged_in=true',
        ];
        $response = $this->buildResponse($headers);

        $this->send($response);

        $expected = array_map(fn ($header) => [$header, false], $headers);
        $this->assertSame($expected, $this->emitted);
    }

    public function testSendEmitsAllSetCookieHeaders()
    {
        $response = $this->buildResponse([
            'Set-Cookie: access_token=abc; HttpOnly',
            'Content-Type: application/json',
            'Set-Cookie: refresh_token=def; HttpOnly',
            'Set-Cookie: logged_in=true',
        ]);

        $this->send($response);

        $cookies = array_values(array_filter(
            array_column($this->emitted, 0),
            fn ($line) => str_starts_with($line, 'Set-Cookie:')
        ));
        $this->assertSame([
            'Set-Cookie: access_token=abc; HttpOnly',
            'Set-Cookie: refresh_token=def; HttpOnly',
            'Set-Cookie: logged_in=true',
        ], $cookies);
    }

    public function testSendEchoesBody()
    {
        $response = $this->buildResponse(['Content-Type: application/json']);

        $output = $this->send($response);

        $this->assertSame($response->body(), $output);
    }

    public function testSendEmitsStatusCode()
    {
        $response = new Response(['body' => '', 'httpCode' => 404, 'headers' => []]);

        $this->send($response);

        $this->assertSame([404], $this->statuses);
    }

    public function testSendWithNoHeadersEmitsNothing()
    {
        $response = $this->buildResponse([]);

        $this->send($response);

        $this->assertSame([], $this->emitted);
    }

    public function testSendLogsNothingWhenHeadersWereNotSent()
    {
        $response = $this->buildResponse(['Content-Type: application/json']);

        $output = $this->send($response);

        $this->assertSame([], $this->logger->lines);
        $this->assertSame([200], $this->statuses);
        $this->assertSame([['Content-Type: application/json', false]], $this->emitted);
        $this->assertSame($response->body(), $output);
    }

    public function testSendWarnsOnceWhenHeadersWereAlreadySent()
    {
        $this->sender = $this->buildSender(true, '/app/x.php', 12);
        $response = $this->buildResponse([
            'Content-Type: application/json',
            'Set-Cookie: access_token=abc; HttpOnly',
        ]);

        $this->send($response);

        $this->assertSame([[
            'warn',
            'ResponseSender headers already sent (output started at /app/x.php:12); '
                . 'status 200 and 2 headers dropped',
        ]], $this->logger->lines);
    }

    public function testSendSkipsStatusAndHeadersWhenHeadersWereAlreadySent()
    {
        $this->sender = $this->buildSender(true, '/app/x.php', 12);

        $this->send($this->buildResponse(['Content-Type: application/json']));

        $this->assertSame([], $this->statuses);
        $this->assertSame([], $this->emitted);
    }

    public function testSendEchoesBodyWhenHeadersWereAlreadySent()
    {
        $this->sender = $this->buildSender(true, '/app/x.php', 12);
        $response = $this->buildResponse(['Content-Type: application/json']);

        $output = $this->send($response);

        $this->assertSame($response->body(), $output);
    }

    public function testSendLogsTheClampedStatusCode()
    {
        $this->sender = $this->buildSender(true, '/app/x.php', 12);
        $response = new Response(['body' => '', 'httpCode' => 0, 'headers' => []]);

        $this->send($response);

        $this->assertSame([[
            'warn',
            'ResponseSender headers already sent (output started at /app/x.php:12); '
                . 'status 500 and 0 headers dropped',
        ]], $this->logger->lines);
    }

    /**
     * @dataProvider outputLocationProvider
     */
    public function testSendLogsTheOutputLocation(string $file, int $line, string $location)
    {
        $this->sender = $this->buildSender(true, $file, $line);

        $this->send($this->buildResponse([]));

        $this->assertSame([[
            'warn',
            "ResponseSender headers already sent (output started at {$location}); "
                . 'status 200 and 0 headers dropped',
        ]], $this->logger->lines);
    }

    public function outputLocationProvider(): array
    {
        return [
            'line feed' => ["/app/x\n[ERROR] forged.php", 3, '/app/x\n[ERROR] forged.php:3'],
            'carriage return and tab' => ["/app/\r\tx.php", 4, '/app/\r\tx.php:4'],
            'other control characters' => ["/app/\x00\x01\x7F.php", 5, '/app/\x00\x01\x7F.php:5'],
            'empty file' => ['', 0, 'unknown location'],
        ];
    }

    private function buildSender(bool $headersSent, string $file, int $line): ResponseSender
    {
        return new ResponseSender(
            function (string $header, bool $replace): void {
                $this->emitted[] = [$header, $replace];
            },
            function (int $code): void {
                $this->statuses[] = $code;
            },
            fn (): array => [$headersSent, $file, $line]
        );
    }

    private function send(Response $response): string
    {
        ob_start();
        $this->sender->send($response);
        return ob_get_clean();
    }

    private function buildResponse(array $headers): Response
    {
        return new Response([
            'body' => '{"ok":true}',
            'httpCode' => 200,
            'headers' => $headers,
        ]);
    }

    /**
     * @dataProvider statusCodeProvider
     */
    public function testSendClampsInvalidStatusCodes(int $given, int $expected)
    {
        $response = new Response(['body' => '', 'httpCode' => $given, 'headers' => []]);

        $this->send($response);

        $this->assertSame([$expected], $this->statuses);
    }

    public function statusCodeProvider(): array
    {
        return [
            'zero' => [0, 500],
            'above range' => [600, 500],
            'bad gateway' => [502, 502],
            'gateway timeout' => [504, 504],
        ];
    }
}
