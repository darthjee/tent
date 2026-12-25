<?php

namespace Tent\Tests\Support\Service;

/**
 * Stream wrapper standing for a read-only configuration directory holding only
 * a non-empty `configure.php`. Unlike file permissions, it also refuses writes
 * when the tests run as root.
 */
class ReadOnlyConfigurationStream
{
    /**
     * @var resource|null Stream context, set by PHP.
     */
    public $context;

    // phpcs:disable PSR1.Methods.CamelCapsMethodName -- names set by PHP.

    public function url_stat(string $path, int $flags): array|false
    {
        if (!str_ends_with($path, '/configure.php')) {
            return false;
        }

        return ['mode' => 0100444, 'size' => 1];
    }

    public function stream_open(string $path, string $mode, int $options, ?string &$openedPath): bool
    {
        return false;
    }

    public function unlink(string $path): bool
    {
        return false;
    }

    // phpcs:enable PSR1.Methods.CamelCapsMethodName
}
