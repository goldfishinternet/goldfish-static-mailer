<?php

declare(strict_types=1);

use Goldfish\StaticMailer\HttpClientInterface;
use Goldfish\StaticMailer\Turnstile;
use PHPUnit\Framework\TestCase;

final class TurnstileTest extends TestCase
{
    private array $config;

    protected function setUp(): void
    {
        $this->config = require dirname(__DIR__)
            . '/config/config.example.php';

        $this->config['turnstile']['secret_key'] = 'test-secret';
        $this->config['turnstile']['action'] = 'contact';
        $this->config['turnstile']['timeout'] = 10;

        $this->config['app']['allowed_hostnames'] = [
            'example.com',
            'www.example.com',
        ];
    }

    public function testSuccessfulVerification(): void
    {
        $turnstile = $this->createTurnstile(
            $this->validResponse()
        );

        self::assertTrue(
            $turnstile->verify('test-token')
        );
    }

    public function testFailedVerification(): void
    {
        $turnstile = $this->createTurnstile([
            'success' => false,
            'error-codes' => ['invalid-input-response'],
        ]);

        self::assertFalse(
            $turnstile->verify('invalid-token')
        );
    }

    public function testExpiredTokenIsRejected(): void
    {
        $turnstile = $this->createTurnstile([
            'success' => false,
            'error-codes' => ['timeout-or-duplicate'],
        ]);

        self::assertFalse(
            $turnstile->verify('expired-token')
        );
    }

    public function testIncorrectHostnameIsRejected(): void
    {
        $response = $this->validResponse();
        $response['hostname'] = 'unauthorised.example.com';

        $turnstile = $this->createTurnstile($response);

        self::assertFalse(
            $turnstile->verify('test-token')
        );
    }

    public function testAlternativeHostnameIsAccepted(): void
    {
        $response = $this->validResponse();
        $response['hostname'] = 'www.example.com';

        $turnstile = $this->createTurnstile($response);

        self::assertTrue(
            $turnstile->verify('test-token')
        );
    }

    public function testHostnameIsCaseInsensitive(): void
    {
        $response = $this->validResponse();
        $response['hostname'] = 'EXAMPLE.COM';

        $turnstile = $this->createTurnstile($response);

        self::assertTrue(
            $turnstile->verify('test-token')
        );
    }

    public function testIncorrectActionIsRejected(): void
    {
        $response = $this->validResponse();
        $response['action'] = 'login';

        $turnstile = $this->createTurnstile($response);

        self::assertFalse(
            $turnstile->verify('test-token')
        );
    }

    public function testMissingHostnameIsRejected(): void
    {
        $response = $this->validResponse();

        unset($response['hostname']);

        $turnstile = $this->createTurnstile($response);

        self::assertFalse(
            $turnstile->verify('test-token')
        );
    }

    public function testMissingActionIsRejected(): void
    {
        $response = $this->validResponse();

        unset($response['action']);

        $turnstile = $this->createTurnstile($response);

        self::assertFalse(
            $turnstile->verify('test-token')
        );
    }

    public function testMalformedResponseIsRejected(): void
    {
        $turnstile = $this->createTurnstile([]);

        self::assertFalse(
            $turnstile->verify('test-token')
        );
    }

    public function testNonBooleanSuccessIsRejected(): void
    {
        $response = $this->validResponse();
        $response['success'] = 'true';

        $turnstile = $this->createTurnstile($response);

        self::assertFalse(
            $turnstile->verify('test-token')
        );
    }

    public function testEmptyTokenDoesNotCallApi(): void
    {
        $client = $this->createMock(
            HttpClientInterface::class
        );

        $client->expects(self::never())
            ->method('post');

        $turnstile = new Turnstile(
            $this->config,
            $client
        );

        self::assertFalse(
            $turnstile->verify('')
        );
    }

    public function testOversizedTokenDoesNotCallApi(): void
    {
        $client = $this->createMock(
            HttpClientInterface::class
        );

        $client->expects(self::never())
            ->method('post');

        $turnstile = new Turnstile(
            $this->config,
            $client
        );

        self::assertFalse(
            $turnstile->verify(str_repeat('A', 2049))
        );
    }

    public function testMissingSecretThrowsException(): void
    {
        $this->config['turnstile']['secret_key'] = '';

        $client = $this->createMock(
            HttpClientInterface::class
        );

        $client->expects(self::never())
            ->method('post');

        $turnstile = new Turnstile(
            $this->config,
            $client
        );

        $this->expectException(RuntimeException::class);

        $turnstile->verify('test-token');
    }

    public function testCorrectApiParametersAreSent(): void
    {
        $client = $this->createMock(
            HttpClientInterface::class
        );

        $client->expects(self::once())
            ->method('post')
            ->with(
                'https://challenges.cloudflare.com/turnstile/v0/siteverify',
                [
                    'secret'   => 'test-secret',
                    'response' => 'test-token',
                    'remoteip' => '192.0.2.1',
                ],
                10
            )
            ->willReturn($this->validResponse());

        $turnstile = new Turnstile(
            $this->config,
            $client
        );

        self::assertTrue(
            $turnstile->verify(
                'test-token',
                '192.0.2.1'
            )
        );
    }

    public function testInvalidIpAddressIsOmitted(): void
    {
        $client = $this->createMock(
            HttpClientInterface::class
        );

        $client->expects(self::once())
            ->method('post')
            ->with(
                'https://challenges.cloudflare.com/turnstile/v0/siteverify',
                [
                    'secret'   => 'test-secret',
                    'response' => 'test-token',
                ],
                10
            )
            ->willReturn($this->validResponse());

        $turnstile = new Turnstile(
            $this->config,
            $client
        );

        self::assertTrue(
            $turnstile->verify(
                'test-token',
                'invalid-ip'
            )
        );
    }

    public function testApiFailureThrowsException(): void
    {
        $client = $this->createMock(
            HttpClientInterface::class
        );

        $client->expects(self::once())
            ->method('post')
            ->willThrowException(
                new RuntimeException('HTTP request failed.')
            );

        $turnstile = new Turnstile(
            $this->config,
            $client
        );

        $this->expectException(RuntimeException::class);

        $turnstile->verify('test-token');
    }

    private function validResponse(): array
    {
        return [
            'success'  => true,
            'hostname' => 'example.com',
            'action'   => 'contact',
        ];
    }

    private function createTurnstile(array $response): Turnstile
    {
        $client = $this->createStub(
            HttpClientInterface::class
        );

        $client->method('post')
            ->willReturn($response);

        return new Turnstile(
            $this->config,
            $client
        );
    }
}