<?php

declare(strict_types=1);

namespace Goldfish\StaticMailer;

use RuntimeException;

final class RateLimiter
{
    public function __construct(
        private readonly array $config
    ) {
    }

    public function allow(string $ipAddress): bool
    {
        $settings = $this->config['rate_limit'];

        if (!($settings['enabled'] ?? true)) {
            return true;
        }

        if (!filter_var($ipAddress, FILTER_VALIDATE_IP)) {
            return false;
        }

        $maxAttempts = (int) ($settings['max_attempts'] ?? 5);
        $window = (int) ($settings['window'] ?? 900);
        $retention = (int) ($settings['retention'] ?? 86400);

        $storagePath = rtrim(
            $settings['storage_path'],
            '/\\'
        );

        if ($maxAttempts < 1 || $window < 1) {
            throw new RuntimeException(
                'Invalid rate limiter configuration.'
            );
        }

        $retention = max($window, $retention);

        // Ensure storage directory exists
        if (
            !is_dir($storagePath)
            && !@mkdir($storagePath, 0700, true)
            && !is_dir($storagePath)
        ) {
            throw new RuntimeException(
                'Unable to create rate limiter storage.'
            );
        }

        // Shared lock for all rate limiter operations
        $lock = @fopen(
            $storagePath . '/rate.lock',
            'c'
        );

        if ($lock === false) {
            throw new RuntimeException(
                'Unable to open rate limiter lock.'
            );
        }

        try {

            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException(
                    'Unable to acquire rate limiter lock.'
                );
            }

            // Automatically remove expired files
            $this->garbageCollect(
                $storagePath,
                $retention
            );

            // Normalise and hash the IP address
            $key = hash('sha256', inet_pton($ipAddress));

            $filename = $storagePath
                . '/rate-' . $key . '.json';

            // Load previous attempts
            $attempts = $this->readAttempts($filename);

            $now = time();

            // Remove expired attempts
            $attempts = array_values(
                array_filter(
                    $attempts,
                    static fn ($timestamp): bool =>
                        is_int($timestamp)
                        && $timestamp > ($now - $window)
                )
            );

            // Reject excessive requests
            if (count($attempts) >= $maxAttempts) {
                return false;
            }

            // Record the current attempt
            $attempts[] = $now;

            $this->writeAttempts(
                $filename,
                $attempts
            );

            return true;

        } finally {

            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function readAttempts(string $filename): array
    {
        if (!is_file($filename)) {
            return [];
        }

        $contents = @file_get_contents($filename);

        if ($contents === false) {
            throw new RuntimeException(
                'Unable to read rate limiter data.'
            );
        }

        $attempts = json_decode(
            $contents,
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        if (!is_array($attempts)) {
            throw new RuntimeException(
                'Invalid rate limiter data.'
            );
        }

        return $attempts;
    }

    private function writeAttempts(
        string $filename,
        array $attempts
    ): void {
        $data = json_encode(
            $attempts,
            JSON_THROW_ON_ERROR
        );

        // Write to a temporary file before replacing
        $temporary = $filename . '.tmp';

        try {

            if (
                @file_put_contents($temporary, $data)
                !== strlen($data)
            ) {
                throw new RuntimeException(
                    'Unable to write rate limiter data.'
                );
            }

            if (!@rename($temporary, $filename)) {
                throw new RuntimeException(
                    'Unable to replace rate limiter data.'
                );
            }

        } finally {

            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    private function garbageCollect(
        string $storagePath,
        int $retention
    ): void {
        $cutoff = time() - $retention;

        $files = glob(
            $storagePath . '/rate-*.json'
        );

        if ($files === false) {
            return;
        }

        foreach ($files as $file) {

            if (is_link($file) || !is_file($file)) {
                continue;
            }

            clearstatcache(true, $file);

            $modified = @filemtime($file);

            if ($modified !== false && $modified < $cutoff) {
                @unlink($file);
            }
        }
    }
}