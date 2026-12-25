<?php

namespace Tent\Tests\Integration;

require_once __DIR__ . '/Support/TentIntegrationServer.php';

use PHPUnit\Framework\TestCase;
use Tent\Tests\Integration\Support\TentIntegrationServer;

/**
 * Integration coverage for the first-run configuration flow: real HTTP
 * requests against a real PHP built-in server running `index.php`'s actual
 * bootstrap, no mocking.
 */
class SetupConfigurationTest extends TestCase
{
    private ?TentIntegrationServer $server = null;

    protected function tearDown(): void
    {
        $this->server?->stop();
        $this->server = null;
    }

    public function testUnconfiguredBootstrapRegistersOnlyTheSetupRoutes(): void
    {
        $this->server = new TentIntegrationServer();
        $this->server->start();

        $status = $this->server->get('/api/setup/status');
        $this->assertSame(200, $status['status']);
        $this->assertSame(['configured' => false], json_decode($status['body'], true));

        $missing = $this->server->get('/not-a-real-route');
        $this->assertSame(404, $missing['status']);
    }

    public function testUnconfiguredBootstrapServesTheSetupWizardStaticAssets(): void
    {
        $this->server = new TentIntegrationServer();
        $this->server->writeSetupStaticFixture('index.html', '<html>setup-wizard</html>');
        $this->server->writeSetupStaticFixture('assets/app.js', 'console.log("setup-wizard");');
        $this->server->start();

        $root = $this->server->get('/');
        $this->assertSame(200, $root['status']);
        $this->assertSame('<html>setup-wizard</html>', $root['body']);

        $asset = $this->server->get('/assets/app.js');
        $this->assertSame(200, $asset['status']);
        $this->assertSame('console.log("setup-wizard");', $asset['body']);
    }

    public function testLegacyConfigurePhpBootstrapsAsBefore(): void
    {
        $this->server = new TentIntegrationServer();
        $configurationDir = $this->server->configurationDir();

        file_put_contents($configurationDir . '/marker', 'legacy-ok');
        file_put_contents($configurationDir . '/configure.php', $this->ruleDefinition($configurationDir));

        $this->server->start();

        $marker = $this->server->get('/marker');
        $this->assertSame(200, $marker['status']);
        $this->assertSame('legacy-ok', $marker['body']);

        // The setup-only routes must never be registered once configured.
        $status = $this->server->get('/api/setup/status');
        $this->assertSame(404, $status['status']);
    }

    public function testFirstRequestBackfillsTheMarkerAndSetupStaysClosed(): void
    {
        $this->server = new TentIntegrationServer();
        $configurationDir = $this->server->configurationDir();

        file_put_contents($configurationDir . '/marker', 'legacy-ok');
        file_put_contents($configurationDir . '/configure.php', $this->ruleDefinition($configurationDir));

        $this->server->start();

        $this->assertSame(200, $this->server->get('/marker')['status']);

        $marker = json_decode((string) file_get_contents($this->server->lockMarkerPath()), true);
        $this->assertSame('backfill', $marker['method']);

        unlink($configurationDir . '/configure.php');

        $this->assertSame(404, $this->server->get('/api/setup/status')['status']);
        $this->assertSame(404, $this->server->post('/api/setup/configure', $this->configureBody('a'))['status']);
        $this->assertFileDoesNotExist($this->server->configurationJsonPath());
    }

    public function testConfigurationJsonBootstrapsViaTheLoader(): void
    {
        $this->server = new TentIntegrationServer();
        $configurationDir = $this->server->configurationDir();

        file_put_contents($configurationDir . '/marker', 'json-ok');
        file_put_contents($this->server->configurationJsonPath(), $this->ruleDefinitionJson($configurationDir));

        $this->server->start();

        $marker = $this->server->get('/marker');
        $this->assertSame(200, $marker['status']);
        $this->assertSame('json-ok', $marker['body']);

        $status = $this->server->get('/api/setup/status');
        $this->assertSame(404, $status['status']);
    }

    public function testConcurrentConfigureRequestsOnlyOneWinsTheLockRace(): void
    {
        $this->server = new TentIntegrationServer();
        $this->server->start();

        $bodyA = $this->configureBody('rule-a');
        $bodyB = $this->configureBody('rule-b');

        $responses = TentIntegrationServer::concurrentPosts(
            $this->server->baseUrl() . '/api/setup/configure',
            [$bodyA, $bodyB]
        );

        $statuses = array_column($responses, 'status');
        sort($statuses);
        // Exactly one request wins the lock (200). The loser sees either a
        // true race, "409 already_configured" (the marker already existed
        // when it attempted to claim it), or, when it completed first,
        // "404" (the setup routes are no longer registered) — both document
        // the same outcome from the loser's perspective (see
        // frontend-design.md § Error handling for a lock race); which one
        // occurs depends on timing neither this test nor the production
        // code controls.
        $this->assertSame(200, $statuses[0]);
        $this->assertContains($statuses[1], [404, 409]);

        $winningIndex = $responses[0]['status'] === 200 ? 0 : 1;
        $winningBody = $winningIndex === 0 ? $bodyA : $bodyB;

        $this->assertFileExists($this->server->configurationJsonPath());
        $this->assertSame(
            json_decode($winningBody, true),
            json_decode((string) file_get_contents($this->server->configurationJsonPath()), true)
        );

        $marker = json_decode((string) file_get_contents($this->server->lockMarkerPath()), true);
        $this->assertSame('setup-wizard', $marker['method']);
    }

    /**
     * Builds the body of a configure.php rule serving `configurationDir` as
     * static files, used to make `/marker` observable.
     *
     * @param string $configurationDir
     * @return string
     */
    private function ruleDefinition(string $configurationDir): string
    {
        $encodedDir = var_export($configurationDir, true);

        return "<?php\n"
            . "Tent\\Configuration::buildRule([\n"
            . "    'handler' => ['type' => 'static', 'location' => {$encodedDir}],\n"
            . "    'matchers' => [['method' => 'GET', 'uri' => '/marker', 'type' => 'exact']],\n"
            . "]);\n";
    }

    /**
     * Builds the JSON equivalent of ruleDefinition(), for `configuration.json`.
     *
     * @param string $configurationDir
     * @return string
     */
    private function ruleDefinitionJson(string $configurationDir): string
    {
        return (string) json_encode([
            'rules' => [
                [
                    'handler' => ['type' => 'static', 'location' => $configurationDir],
                    'matchers' => [['method' => 'GET', 'uri' => '/marker', 'type' => 'exact']],
                ],
            ],
        ]);
    }

    /**
     * Builds a valid `POST /api/setup/configure` body naming one distinguishable rule.
     *
     * @param string $name
     * @return string
     */
    private function configureBody(string $name): string
    {
        return (string) json_encode([
            'rules' => [
                [
                    'name' => $name,
                    'handler' => ['type' => 'proxy', 'host' => 'http://example.invalid'],
                    'matchers' => [['method' => 'GET', 'uri' => '/' . $name, 'type' => 'exact']],
                ],
            ],
        ]);
    }
}
