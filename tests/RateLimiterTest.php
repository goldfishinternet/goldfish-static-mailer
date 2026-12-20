<?php

declare(strict_types=1);

use Goldfish\StaticMailer\RateLimiter;
use PHPUnit\Framework\TestCase;

final class RateLimiterTest extends TestCase
{
    private array $config;
    private string $storagePath;
    private RateLimiter $rateLimiter;

    protected function setUp(): void
    {
        $this->storagePath = sys_get_temp_dir()
            . '/goldfish-test-'
            . bin2hex(random_bytes(8));

        mkdir($this->storagePath, 0700, true);

        $this->config = require dirname(__DIR__)
            . '/config/config.example.php';

        $this->config['rate_limit'] = [
            'enabled'      => true,
            'max_attempts' => 5,
            'window'       => 900,
            'retention'    => 86400,
            'storage_path' => $this->storagePath,
        ];

        $this->rateLimiter = new RateLimiter($this->config);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->storagePath . '/*') ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }

        rmdir($this->storagePath);
    }

    public function testFirstRequestIsAllowed(): void
    {
        self::assertTrue(
            $this->rateLimiter->allow('192.0.2.1')
        );
    }

    public function testRequestsUpToLimitAreAllowed(): void
    {
        for ($i = 0; $i < 5; $i++) {
            self::assertTrue(
                $this->rateLimiter->allow('192.0.2.1')
            );
        }
    }

    public function testExcessiveRequestsAreBlocked(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->rateLimiter->allow('192.0.2.1');
        }

        self::assertFalse(
            $this->rateLimiter->allow('192.0.2.1')
        );
    }

    public function testDifferentIpAddressesAreIndependent(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->rateLimiter->allow('192.0.2.1');
        }

        self::assertFalse(
            $this->rateLimiter->allow('192.0.2.1')
        );

        self::assertTrue(
            $this->rateLimiter->allow('192.0.2.2')
        );
    }

    public function testExpiredAttemptsAreIgnored(): void
    {
        $filename = $this->rateFilename('192.0.2.1');

        file_put_contents(
            $filename,
            json_encode(
                array_fill(0, 5, time() - 901)
            )
        );

        self::assertTrue(
            $this->rateLimiter->allow('192.0.2.1')
        );

        $attempts = json_decode(
            file_get_contents($filename),
            true
        );

        self::assertCount(1, $attempts);
    }

    public function testGarbageCollectionDeletesOldFiles(): void
    {
        $filename = $this->rateFilename('192.0.2.1');

        file_put_contents($filename, '[]');

        touch($filename, time() - 86401);

        $this->rateLimiter->allow('192.0.2.2');

        self::assertFileDoesNotExist($filename);
    }

    public function testGarbageCollectionPreservesRecentFiles(): void
    {
        $filename = $this->rateFilename('192.0.2.1');

        file_put_contents($filename, '[]');

        touch($filename, time() - 3600);

        $this->rateLimiter->allow('192.0.2.2');

        self::assertFileExists($filename);
    }

    public function testGarbageCollectionPreservesLockFile(): void
    {
        $filename = $this->storagePath . '/rate.lock';

        touch($filename, time() - 172800);

        $this->rateLimiter->allow('192.0.2.1');

        self::assertFileExists($filename);
    }

    public function testGarbageCollectionPreservesUnrelatedFiles(): void
    {
        $filename = $this->storagePath . '/unrelated.txt';

        file_put_contents($filename, 'Do not delete.');

        touch($filename, time() - 172800);

        $this->rateLimiter->allow('192.0.2.1');

        self::assertFileExists($filename);
    }

    public function testDisabledRateLimiterAllowsRequests(): void
    {
        $this->config['rate_limit']['enabled'] = false;

        $rateLimiter = new RateLimiter($this->config);

        for ($i = 0; $i < 10; $i++) {
            self::assertTrue(
                $rateLimiter->allow('192.0.2.1')
            );
        }

        self::assertFileDoesNotExist(
            $this->rateFilename('192.0.2.1')
        );
    }

    public function testInvalidIpAddressIsRejected(): void
    {
        self::assertFalse(
            $this->rateLimiter->allow('not-an-ip')
        );
    }

    public function testIpv6AddressIsAccepted(): void
    {
        self::assertTrue(
            $this->rateLimiter->allow('2001:db8::1')
        );
    }

    public function testAttemptsPersistAcrossInstances(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->rateLimiter->allow('192.0.2.1');
        }

        $newRateLimiter = new RateLimiter($this->config);

        self::assertFalse(
            $newRateLimiter->allow('192.0.2.1')
        );
    }

    private function rateFilename(string $ipAddress): string
    {
        return $this->storagePath
            . '/rate-'
            . hash('sha256', inet_pton($ipAddress))
            . '.json';
    }
}