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
        $storagePath = $settings['storage_path'];

        if ($maxAttempts < 1 || $window < 1) {
            throw new RuntimeException(
                'Invalid rate limiter configuration.'
            );
        }

        // Ensure storage directory exists
        if (
            !is_dir($storagePath)
            && !mkdir($storagePath, 0700, true)
            && !is_dir($storagePath)
        ) {
            throw new RuntimeException(
                'Unable to create rate limiter storage.'
            );
        }

        // Automatically remove expired rate limiter files
        $this->garbageCollect(
            $storagePath,
            max($window, (int) ($settings['retention'] ?? 86400))
        );

        // Normalise and hash the IP address
        $key = hash('sha256', inet_pton($ipAddress));

        $filename = rtrim($storagePath, '/\\')
            . '/rate-' . $key . '.json';

        $handle = fopen($filename, 'c+');

        if ($handle === false) {
            throw new RuntimeException(
                'Unable to open rate limiter storage.'
            );
        }

        try {

            // Prevent concurrent requests modifying the same file
            if (!flock($handle, LOCK_EX)) {
                throw new RuntimeException(
                    'Unable to lock rate limiter storage.'
                );
            }

            rewind($handle);

            $contents = stream_get_contents($handle);

            if ($contents === false) {
                throw new RuntimeException(
                    'Unable to read rate limiter storage.'
                );
            }

            $attempts = $contents === ''
                ? []
                : json_decode(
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

            // Reject requests exceeding the limit
            if (count($attempts) >= $maxAttempts) {
                return false;
            }

            // Record the current attempt
            $attempts[] = $now;

            $data = json_encode(
                $attempts,
                JSON_THROW_ON_ERROR
            );

            // Rewrite the file while retaining the lock
            rewind($handle);

            if (
                !ftruncate($handle, 0)
                || fwrite($handle, $data) !== strlen($data)
                || !fflush($handle)
            ) {
                throw new RuntimeException(
                    'Unable to save rate limiter data.'
                );
            }

            return true;

        } finally {

            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    private function garbageCollect(
        string $storagePath,
        int $retention
    ): void {
        $cutoff = time() - $retention;

        $files = glob(
            rtrim($storagePath, '/\\') . '/rate-*.json'
        );

        if ($files === false) {
            return;
        }

        foreach ($files as $file) {

            if (is_link($file) || !is_file($file)) {
                continue;
            }

            $modified = @filemtime($file);

            if ($modified === false || $modified >= $cutoff) {
                continue;
            }

            // Truncate expired data under an exclusive lock.
            // Retain the file to avoid unlinking an active lock.
            $handle = @fopen($file, 'r+');

            if ($handle === false) {
                continue;
            }

            try {
                if (!flock($handle, LOCK_EX | LOCK_NB)) {
                    continue;
                }

                $stat = fstat($handle);

                if ($stat !== false && $stat['mtime'] < $cutoff) {
                    ftruncate($handle, 0);
                    fflush($handle);
                }

            } finally {
                fclose($handle);
            }
        }
    }
}