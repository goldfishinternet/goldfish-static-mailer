<?php

declare(strict_types=1);

namespace Goldfish\StaticMailer;

use RuntimeException;

final class Turnstile
{
    private const VERIFY_URL =
        'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public function __construct(
        private readonly array $config
    ) {
    }

    public function verify(
        string $token,
        ?string $ipAddress = null
    ): bool {
        $settings = $this->config['turnstile'];

        // Reject missing or excessively long tokens
        if ($token === '' || strlen($token) > 2048) {
            return false;
        }

        $secret = $settings['secret_key'] ?? '';

        if ($secret === '') {
            throw new RuntimeException(
                'Turnstile secret key is not configured.'
            );
        }

        $payload = [
            'secret'   => $secret,
            'response' => $token,
        ];

        if (
            $ipAddress !== null
            && filter_var($ipAddress, FILTER_VALIDATE_IP)
        ) {
            $payload['remoteip'] = $ipAddress;
        }

        $timeout = (int) ($settings['timeout'] ?? 10);

        $curl = curl_init(self::VERIFY_URL);

        if ($curl === false) {
            throw new RuntimeException(
                'Unable to initialise Turnstile verification.'
            );
        }

        try {
            curl_setopt_array($curl, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => http_build_query($payload),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_HTTPHEADER     => [
                    'Content-Type: application/x-www-form-urlencoded',
                    'Accept: application/json',
                ],
            ]);

            $response = curl_exec($curl);

            $status = curl_getinfo(
                $curl,
                CURLINFO_HTTP_CODE
            );

            if ($response === false || $status !== 200) {
                throw new RuntimeException(
                    'Turnstile verification service unavailable.'
                );
            }

        } finally {
            curl_close($curl);
        }

        $result = json_decode($response, true);

        if (!is_array($result)) {
            throw new RuntimeException(
                'Invalid response from Turnstile.'
            );
        }

        // Verify successful challenge
        if (($result['success'] ?? false) !== true) {
            return false;
        }

        // Verify hostname
        $hostname = strtolower($result['hostname'] ?? '');

        $allowedHostnames = array_map(
            'strtolower',
            $this->config['app']['allowed_hostnames'] ?? []
        );

        if (!in_array($hostname, $allowedHostnames, true)) {
            return false;
        }

        // Verify action
        $expectedAction = $settings['action'] ?? 'contact';

        if (($result['action'] ?? '') !== $expectedAction) {
            return false;
        }

        return true;
    }
}