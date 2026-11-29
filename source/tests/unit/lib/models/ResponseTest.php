<?php

namespace Tent\Tests\Models;

require_once __DIR__ . '/../../../support/loader.php';

use PHPUnit\Framework\TestCase;
use Tent\Models\Response;
use Tent\Models\Request;

class ResponseTest extends TestCase
{
    public function testConstructorAndGetters()
    {
        $body = 'Hello, world!';
        $httpCode = 200;
        $headerLines = ['Content-Type: text/plain'];
        $request = new Request([]);

        $response = new Response([
            'body' => $body,
            'httpCode' => $httpCode,
            'headers' => $headerLines,
            'request' => $request
        ]);

        $this->assertEquals($body, $response->body());
        $this->assertEquals($httpCode, $response->httpCode());
        $this->assertEquals($headerLines, $response->headers());
        $this->assertEquals($request, $response->request());
    }

    public function testSetBody()
    {
        $request = new Request([]);
        $response = new Response([
            'body' => 'foo', 'httpCode' => 200, 'headers' => [], 'request' => $request
        ]);
        $response->setBody('bar');
        $this->assertEquals('bar', $response->body());
    }

    public function testSetHttpCode()
    {
        $request = new Request([]);
        $response = new Response(['body' => 'foo', 'httpCode' => 200, 'headers' => [], 'request' => $request]);
        $response->setHttpCode(404);
        $this->assertEquals(404, $response->httpCode());
    }

    public function testSetHeaders()
    {
        $request = new Request([]);
        $response = new Response(['body' => 'foo', 'httpCode' => 200, 'headers' => [], 'request' => $request]);
        $headers = ['X-Test: ok', 'Content-Type: text/html'];
        $response->setHeaders($headers);
        $this->assertEquals($headers, $response->headers());
    }

    public function testSetHeaderAddsHeaderWhenNoneExists()
    {
        $request = new Request([]);
        $response = new Response(['body' => 'foo', 'httpCode' => 200, 'headers' => [], 'request' => $request]);
        $response->setHeader('X-Test', 'ok');
        $this->assertEquals(['X-Test: ok'], $response->headers());
    }

    public function testSetHeaderReplacesExistingHeaderIgnoringCase()
    {
        $request = new Request([]);
        $headers = ['x-test: old'];
        $response = new Response(['body' => 'foo', 'httpCode' => 200, 'headers' => $headers, 'request' => $request]);
        $response->setHeader('X-Test', 'new');
        $this->assertSame(['X-Test: new'], $response->headers());
    }

    public function testSetHeaderReplacesAllLinesOfRepeatedHeader()
    {
        $request = new Request([]);
        $headers = ['Set-Cookie: a=1', 'Set-Cookie: b=2'];
        $response = new Response(['body' => 'foo', 'httpCode' => 200, 'headers' => $headers, 'request' => $request]);
        $response->setHeader('Set-Cookie', 'c=3');
        $this->assertSame(['Set-Cookie: c=3'], $response->headers());
    }

    public function testSetHeaderKeepsOtherLinesInOrderAndAppendsNewLine()
    {
        $request = new Request([]);
        $headers = ['Content-Type: text/plain', 'X-Test: old', 'HTTP/1.1 200 OK', 'X-Test-Other: kept'];
        $response = new Response(['body' => 'foo', 'httpCode' => 200, 'headers' => $headers, 'request' => $request]);
        $response->setHeader('X-Test', 'new');
        $this->assertSame(
            ['Content-Type: text/plain', 'HTTP/1.1 200 OK', 'X-Test-Other: kept', 'X-Test: new'],
            $response->headers()
        );
    }

    public function testSetHeaderReindexesHeaders()
    {
        $request = new Request([]);
        $headers = [0 => 'A: 1', 2 => 'B: 2'];
        $response = new Response(['body' => 'foo', 'httpCode' => 200, 'headers' => $headers, 'request' => $request]);
        $response->setHeader('C', '3');
        $this->assertSame([0, 1, 2], array_keys($response->headers()));
    }

    public function testSetHeaderStripsLineBreaksFromNameAndValue()
    {
        $request = new Request([]);
        $response = new Response(['body' => 'foo', 'httpCode' => 200, 'headers' => [], 'request' => $request]);
        $value = $response->setHeader("X-A\r\n", "v\r\nInjected: 1");
        $this->assertSame(['X-A: vInjected: 1'], $response->headers());
        $this->assertSame('vInjected: 1', $value);
    }

    public function testSetHeaderThrowsForEmptyName()
    {
        $response = new Response(['body' => 'foo', 'httpCode' => 200, 'headers' => []]);
        $this->expectException(\InvalidArgumentException::class);
        $response->setHeader('', 'value');
    }

    public function testSetHeaderThrowsForNameWithOnlyLineBreaks()
    {
        $response = new Response(['body' => 'foo', 'httpCode' => 200, 'headers' => []]);
        $this->expectException(\InvalidArgumentException::class);
        $response->setHeader("\r\n", 'value');
    }

    public function testSetHeaderReturnsValue()
    {
        $request = new Request([]);
        $response = new Response(['body' => 'foo', 'httpCode' => 200, 'headers' => [], 'request' => $request]);
        $this->assertSame('ok', $response->setHeader('X-Test', 'ok'));
    }

    public function testChainedSetters()
    {
        $request = new Request([]);
        $response = new Response(['body' => 'foo', 'httpCode' => 200, 'headers' => [], 'request' => $request]);
        $response->setBody('bar');
        $response->setHttpCode(201);
        $response->setHeaders(['A: B']);
        $this->assertEquals('bar', $response->body());
        $this->assertEquals(201, $response->httpCode());
        $this->assertEquals(['A: B'], $response->headers());
    }

    /**
     * @dataProvider successfulHttpCodesProvider
     */
    public function testIsSuccessfulReturnsTrueFor2xxCodes(int $httpCode)
    {
        $response = new Response(['body' => '', 'httpCode' => $httpCode, 'headers' => []]);
        $this->assertTrue($response->isSuccessful());
    }

    /**
     * @dataProvider unsuccessfulHttpCodesProvider
     */
    public function testIsSuccessfulReturnsFalseForNon2xxCodes(int $httpCode)
    {
        $response = new Response(['body' => '', 'httpCode' => $httpCode, 'headers' => []]);
        $this->assertFalse($response->isSuccessful());
    }

    public function successfulHttpCodesProvider(): array
    {
        return [
            'lower boundary (200)' => [200],
            'mid range (204)' => [204],
            'upper boundary (299)' => [299],
        ];
    }

    public function unsuccessfulHttpCodesProvider(): array
    {
        return [
            'redirect (301)' => [301],
            'client error (404)' => [404],
            'server error (500)' => [500],
            'just below range (199)' => [199],
            'just above range (300)' => [300],
        ];
    }

    public function testIsTimeoutIsTrueFor504()
    {
        $response = new Response(['body' => '', 'httpCode' => 504, 'headers' => []]);
        $this->assertTrue($response->isTimeout());
    }

    /**
     * @dataProvider nonTimeoutHttpCodesProvider
     */
    public function testIsTimeoutIsFalseForOtherCodes(int $httpCode)
    {
        $response = new Response(['body' => '', 'httpCode' => $httpCode, 'headers' => []]);
        $this->assertFalse($response->isTimeout());
    }

    public function nonTimeoutHttpCodesProvider(): array
    {
        return [[502], [200], [0]];
    }
}
