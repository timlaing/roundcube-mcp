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
        self::assertStringEndsWith('.json', $files[0]);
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
        mkdir($this->dir, 0700, true);
        chmod($this->dir, 0755);
        $cache = new FileCimdCache($this->dir);
        $cache->set('key', ['identifier' => 'x'], 60);
        self::assertSame([], glob($this->dir . '/*') ?: []);

        // A forged payload placed in a 0755 directory must never be read.
        $forged = $this->dir . '/' . hash('sha256', hash('sha256', 'key')) . '.json';
        file_put_contents($forged, json_encode([
            'expires' => time() + 300,
            'entity' => ['identifier' => 'https://client.example.test/client.json'],
        ]));
        self::assertNull($cache->get('key'));
        self::assertFileExists($forged);

        $link = $this->dir . '-link';
        symlink($this->dir, $link);
        try {
            $linkedCache = new FileCimdCache($link);
            $linkedCache->set('key', ['identifier' => 'x'], 60);
            self::assertNull($linkedCache->get('key'));
        } finally {
            @unlink($link);
        }
    }

    public function testCorruptCacheFileIsDiscarded(): void
    {
        $cache = new FileCimdCache($this->dir);
        $cache->set('key', ['identifier' => 'x'], 60);
        $files = glob($this->dir . '/*') ?: [];
        self::assertCount(1, $files);

        file_put_contents($files[0], '{not json');
        self::assertNull($cache->get('key'));
        self::assertFileDoesNotExist($files[0]);

        file_put_contents($files[0], json_encode(['expires' => time() + 60, 'entity' => 'bad']));
        self::assertNull($cache->get('key'));
        self::assertFileDoesNotExist($files[0]);
    }
}
