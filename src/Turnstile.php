<?php

declare(strict_types=1);

namespace Goldfish\StaticMailer;

use RuntimeException;

final class Turnstile
{
    private const VERIFY_URL =
        'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    private readonly HttpClientInterface $httpClient;

    public function __construct(
        private readonly array $config,
        ?HttpClientInterface $httpClient = null
    ) {
        $this->httpClient = $httpClient
            ?? new CurlHttpClient();
    }

    public function verify(
        string $token,
        ?string $ipAddress = null
    ): bool {
        if ($token === '' || strlen($token) > 2048) {
            return false;
        }

        $settings = $this->config['turnstile'];

        $secret = $settings['secret_key'] ?? '';

        if ($secret === '') {
            throw new RuntimeException(
                'Turnstile secret key is missing.'
            );
        }

        $data = [
            'secret'   => $secret,
            'response' => $token,
        ];

        if (
            $ipAddress !== null
            && filter_var($ipAddress, FILTER_VALIDATE_IP)
        ) {
            $data['remoteip'] = $ipAddress;
        }

        $result = $this->httpClient->post(
            self::VERIFY_URL,
            $data,
            (int) ($settings['timeout'] ?? 10)
        );

        // Temporary local debugging
        error_log('[Turnstile] ' . json_encode([
                'success'     => $result['success'] ?? null,
                'hostname'    => $result['hostname'] ?? null,
                'action'      => $result['action'] ?? null,
                'error-codes' => $result['error-codes'] ?? [],
            ]));

        return $this->validateResponse($result);
    }

    private function validateResponse(array $result): bool
    {
        if (($result['success'] ?? false) !== true) {
            return false;
        }

        $hostname = $result['hostname'] ?? '';

        if (!is_string($hostname)) {
            return false;
        }

        $hostname = strtolower($hostname);

        $allowedHostnames = array_map(
            'strtolower',
            $this->config['app']['allowed_hostnames'] ?? []
        );

        if (!in_array($hostname, $allowedHostnames, true)) {
            return false;
        }

        $expectedAction = $this->config['turnstile']['action']
            ?? 'contact';

        if (($result['action'] ?? '') !== $expectedAction) {
            return false;
        }

        return true;
    }
}