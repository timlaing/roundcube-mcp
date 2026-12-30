<?php

declare(strict_types=1);

namespace RoundcubeMcp\Tests\Unit\Auth;

use PHPUnit\Framework\TestCase;
use RoundcubeMcp\Auth\FileCimdCache;

final class FileCimdCacheTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/rcmcp-cimd-cache-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
    }

    public function testSetGetAndExpiry(): void
    {
        $cache = new FileCimdCache($this->dir);
        self::assertNull($cache->get('key'));

        $cache->set('key', ['identifier' => 'https://client.example.test/client.json'], 60);
        self::assertSame(0700, fileperms($this->dir) & 0777);
        self::assertSame(
            ['identifier' => 'https://client.example.test/client.json'],
            $cache->get('key')
        );
        $files = glob($this->dir . '/*') ?: [];
        self::assertCount(1, $files);
        self::assertSame(0600, fileperms($files[0]) & 0777);

        // Zero TTL never writes a cache entry.
        $cache->set('no-cache', ['identifier' => 'x'], 0);
        self::assertNull($cache->get('no-cache'));

        // Force expiry and verify stale files are removed.
        $file = $files[0];
        file_put_contents($file, json_encode(['expires' => time() - 1, 'entity' => ['identifier' => 'x']]));
        self::assertNull($cache->get('key'));
        self::assertFileDoesNotExist($file);
    }

    public function testUnsafeDirectoryFailsClosed(): void
    {
        mkdir($this->dir, 0755, true);
        $cache = new FileCimdCache($this->dir);
        $cache->set('key', ['identifier' => 'x'], 60);
        self::assertSame([], glob($this->dir . '/*') ?: []);
    }
}
