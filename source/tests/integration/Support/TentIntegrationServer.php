<?php

namespace Tent\Tests\Integration\Support;

/**
 * Spins up a real PHP built-in web server (`php -S`) serving a fresh copy of
 * `index.php`'s bootstrap, for integration tests that exercise real HTTP
 * behavior rather than mocking.
 *
 * `index.php`, `loader.php`, `lib/` and `extension/` are copied (never
 * symlinked: PHP resolves symlinks when computing `__FILE__`/`__DIR__`, which
 * would make `index.php`'s own bootstrap paths resolve back to the real
 * `source/source/` directory) from the real `source/source/` directory into
 * a throwaway app directory, fully owned by this instance. A fresh, empty
 * `configuration/` directory is created alongside them, so each server gets
 * its own isolated configuration state without ever touching the real
 * `source/source/configuration/` directory (shared, in dev Compose, with the
 * `tent_app` service) or `docker_volumes/`.
 *
 * `index.php`'s `.htaccess` rewrites every request to itself; `router.php`
 * reproduces that for the built-in server.
 */
final class TentIntegrationServer
{
    /**
     * @var integer Number of pre-forked PHP_CLI_SERVER_WORKERS the server
     *              starts with, so that truly concurrent requests (see
     *              {@see concurrentPosts()}) are handled by separate worker
     *              processes instead of being serialized one-at-a-time by a
     *              single process, as the built-in server does by default.
     */
    private const WORKER_COUNT = 4;

    /**
     * @var resource|null The server's process handle, once started.
     */
    private $process;

    /**
     * @var array<int, resource> The server process's pipes.
     */
    private array $pipes = [];

    /**
     * @var string Path of the throwaway app directory serving this instance.
     */
    private string $appDir;

    /**
     * @var string Path of this instance's own configuration directory.
     */
    private string $configurationDir;

    /**
     * @var string Path of this instance's `static/setup/` directory, where
     *             the setup wizard's built assets would be shipped.
     */
    private string $setupStaticDir;

    /**
     * @var integer|null Port the server listens on, once started.
     */
    private ?int $port = null;

    /**
     * Builds the throwaway app directory, ready to be started.
     */
    public function __construct()
    {
        $sourceDir = dirname(__DIR__, 3) . '/source';

        $this->appDir = sys_get_temp_dir() . '/tent_integration_' . uniqid();
        mkdir($this->appDir);

        foreach (['index.php', 'loader.php'] as $file) {
            copy($sourceDir . '/' . $file, $this->appDir . '/' . $file);
        }
        foreach (['lib', 'extension'] as $dir) {
            self::copyDirRecursive($sourceDir . '/' . $dir, $this->appDir . '/' . $dir);
        }

        $this->configurationDir = $this->appDir . '/configuration';
        mkdir($this->configurationDir);

        $this->setupStaticDir = $this->appDir . '/static/setup';
        mkdir($this->setupStaticDir, 0777, true);

        file_put_contents($this->appDir . '/router.php', "<?php\nrequire __DIR__ . '/index.php';\n");
    }

    /**
     * Returns the configuration directory's path, for tests to set up the
     * desired bootstrap state (legacy `configure.php`, `configuration.json`,
     * or neither) before calling start().
     *
     * @return string
     */
    public function configurationDir(): string
    {
        return $this->configurationDir;
    }

    /**
     * Returns the path of the lock marker file this instance would write.
     *
     * @return string
     */
    public function lockMarkerPath(): string
    {
        return $this->configurationDir . '/.configured';
    }

    /**
     * Returns the path of the `configuration.json` file this instance would write.
     *
     * @return string
     */
    public function configurationJsonPath(): string
    {
        return $this->configurationDir . '/configuration.json';
    }

    /**
     * Writes a fixture file into this instance's `static/setup/` directory,
     * for tests exercising the setup wizard's static-asset rules. Creates
     * any intermediate subdirectory (e.g. `assets/`) as needed.
     *
     * Must be called before start(), same as configurationDir()/
     * configurationJsonPath() callers do for the configuration directory.
     *
     * @param string $relativePath Path relative to `static/setup/` (e.g. 'assets/app.js').
     * @param string $content      File content to write.
     * @return void
     */
    public function writeSetupStaticFixture(string $relativePath, string $content): void
    {
        $path = $this->setupStaticDir . '/' . ltrim($relativePath, '/');
        $directory = dirname($path);
        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }
        file_put_contents($path, $content);
    }

    /**
     * Starts the PHP built-in server on a free port and waits until it answers.
     *
     * @return void
     */
    public function start(): void
    {
        $this->port = self::findFreePort();

        $environment = array_merge(getenv(), ['PHP_CLI_SERVER_WORKERS' => (string) self::WORKER_COUNT]);

        $this->process = proc_open(
            ['php', '-S', '127.0.0.1:' . $this->port, '-t', $this->appDir, $this->appDir . '/router.php'],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $this->pipes,
            null,
            $environment
        );

        if (!is_resource($this->process)) {
            throw new \RuntimeException('Failed to start the PHP built-in server for integration tests.');
        }

        foreach ($this->pipes as $pipe) {
            stream_set_blocking($pipe, false);
        }

        $this->waitUntilReady();
    }

    /**
     * Terminates the server and removes the throwaway app directory.
     *
     * The whole app directory is owned by this instance (a copy, never a
     * symlink, of the real source files — see the class docblock), so it is
     * safe to remove entirely, recursively.
     *
     * @return void
     */
    public function stop(): void
    {
        if (is_resource($this->process)) {
            foreach ($this->pipes as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
            proc_terminate($this->process);
            proc_close($this->process);
        }

        self::removeDirRecursive($this->appDir);
    }

    /**
     * Returns this running server's base URL.
     *
     * @return string
     */
    public function baseUrl(): string
    {
        return 'http://127.0.0.1:' . $this->port;
    }

    /**
     * Performs a GET request against this server.
     *
     * @param string $path Request path (e.g. '/api/setup/status').
     * @return array{status: integer, body: string} The response.
     */
    public function get(string $path): array
    {
        return $this->request('GET', $path);
    }

    /**
     * Performs a POST request against this server.
     *
     * @param string $path Request path (e.g. '/api/setup/configure').
     * @param string $body Raw request body.
     * @return array{status: integer, body: string} The response.
     */
    public function post(string $path, string $body): array
    {
        return $this->request('POST', $path, $body);
    }

    /**
     * Fires several POST requests against the given URL concurrently, via
     * `curl_multi`, and returns one response per body, in the given order.
     *
     * Used to exercise the atomic write/lock race: the server itself may
     * process them one at a time, but the race decision (claiming the lock
     * marker) is still made independently per request, so exactly one of
     * concurrently-submitted bodies is expected to win it.
     *
     * @param string               $url    Full URL to POST to.
     * @param array<int, string>   $bodies One request body per concurrent POST.
     * @return array<int, array{status: integer, body: string}> One response per body.
     */
    public static function concurrentPosts(string $url, array $bodies): array
    {
        $multiHandle = curl_multi_init();
        $handles = [];

        foreach ($bodies as $index => $body) {
            $handle = curl_init($url);
            curl_setopt_array($handle, [
                CURLOPT_CUSTOMREQUEST => 'POST',
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
                CURLOPT_RETURNTRANSFER => true,
            ]);
            curl_multi_add_handle($multiHandle, $handle);
            $handles[$index] = $handle;
        }

        $running = null;
        do {
            curl_multi_exec($multiHandle, $running);
            curl_multi_select($multiHandle);
        } while ($running > 0);

        $responses = [];
        foreach ($handles as $index => $handle) {
            $responses[$index] = [
                'status' => curl_getinfo($handle, CURLINFO_RESPONSE_CODE),
                'body' => curl_multi_getcontent($handle),
            ];
            curl_multi_remove_handle($multiHandle, $handle);
            curl_close($handle);
        }

        curl_multi_close($multiHandle);

        return $responses;
    }

    /**
     * Performs a request against this server.
     *
     * @param string      $method The HTTP method.
     * @param string      $path   Request path.
     * @param string|null $body   Raw request body, or null for none.
     * @return array{status: integer, body: string} The response.
     */
    private function request(string $method, string $path, ?string $body = null): array
    {
        $handle = curl_init($this->baseUrl() . $path);

        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        ];
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($handle, $options);

        $responseBody = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_close($handle);

        return ['status' => $status, 'body' => (string) $responseBody];
    }

    /**
     * Waits until the server accepts connections, or throws after a timeout.
     *
     * @return void
     */
    private function waitUntilReady(): void
    {
        $deadline = microtime(true) + 5.0;

        while (microtime(true) < $deadline) {
            $connection = @fsockopen('127.0.0.1', $this->port, $errno, $errstr, 0.1);
            if ($connection !== false) {
                fclose($connection);
                return;
            }
            usleep(20000);
        }

        throw new \RuntimeException('Timed out waiting for the PHP built-in server to start.');
    }

    /**
     * Picks a free TCP port on 127.0.0.1.
     *
     * @return integer
     */
    private static function findFreePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        $name = stream_socket_get_name($socket, false);
        fclose($socket);

        return (int) substr($name, strrpos($name, ':') + 1);
    }

    /**
     * Recursively copies a directory's content into a new destination directory.
     *
     * @param string $source      Directory to copy from.
     * @param string $destination Directory to copy into; created if missing.
     * @return void
     */
    private static function copyDirRecursive(string $source, string $destination): void
    {
        mkdir($destination, 0777, true);

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($files as $file) {
            $target = $destination . '/' . $files->getSubPathname();
            if ($file->isDir()) {
                mkdir($target, 0777, true);
            } else {
                copy($file->getPathname(), $target);
            }
        }
    }

    /**
     * Recursively deletes all files and folders inside the given directory,
     * then removes the directory itself. Safe here because the app directory
     * and the configuration directory are both fully owned by this instance.
     *
     * @param string $dir
     * @return void
     */
    private static function removeDirRecursive(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            if ($file->isFile() || $file->isLink()) {
                unlink($file->getPathname());
            } elseif ($file->isDir()) {
                rmdir($file->getPathname());
            }
        }
        rmdir($dir);
    }
}
