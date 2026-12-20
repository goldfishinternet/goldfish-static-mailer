<?php

declare(strict_types=1);

use Goldfish\StaticMailer\Validator;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    private Validator $validator;

    protected function setUp(): void
    {
        $config = require dirname(__DIR__)
            . '/config/config.example.php';

        $this->validator = new Validator($config);
    }

    public function testValidSubmission(): void
    {
        $result = $this->validator->validate(
            $this->validSubmission()
        );

        self::assertTrue($result['valid']);
        self::assertSame([], $result['errors']);
    }

    public function testMissingRequiredField(): void
    {
        $input = $this->validSubmission();

        unset($input['FullName']);

        $result = $this->validator->validate($input);

        self::assertFalse($result['valid']);
        self::assertArrayHasKey('FullName', $result['errors']);
    }

    public function testInvalidEmail(): void
    {
        $input = $this->validSubmission();

        $input['Email'] = 'not-an-email';

        $result = $this->validator->validate($input);

        self::assertFalse($result['valid']);
        self::assertArrayHasKey('Email', $result['errors']);
    }

    public function testOptionalFieldsCanBeEmpty(): void
    {
        $input = $this->validSubmission();

        $input['Telephone'] = '';
        $input['Mobile'] = '';

        $result = $this->validator->validate($input);

        self::assertTrue($result['valid']);
    }

    public function testMaximumFieldLength(): void
    {
        $input = $this->validSubmission();

        $input['FullName'] = str_repeat('A', 256);

        $result = $this->validator->validate($input);

        self::assertFalse($result['valid']);
        self::assertArrayHasKey('FullName', $result['errors']);
    }

    public function testArrayInputIsRejected(): void
    {
        $input = $this->validSubmission();

        $input['Email'] = ['test@example.com'];

        $result = $this->validator->validate($input);

        self::assertFalse($result['valid']);
        self::assertArrayHasKey('Email', $result['errors']);
    }

    public function testUnexpectedFieldsAreIgnored(): void
    {
        $input = $this->validSubmission();

        $input['recipient'] = 'attacker@example.com';

        $result = $this->validator->validate($input);

        self::assertTrue($result['valid']);
        self::assertArrayNotHasKey(
            'recipient',
            $result['fields']
        );
    }

    public function testWhitespaceIsTrimmed(): void
    {
        $input = $this->validSubmission();

        $input['FullName'] = '  Joe Bloggs  ';

        $result = $this->validator->validate($input);

        self::assertTrue($result['valid']);
        self::assertSame(
            'Joe Bloggs',
            $result['fields']['FullName']
        );
    }

    public function testUnicodeInputIsAccepted(): void
    {
        $input = $this->validSubmission();

        $input['FullName'] = 'Hana Māori';
        $input['Message'] = 'Tēnā koe';

        $result = $this->validator->validate($input);

        self::assertTrue($result['valid']);
    }

    public function testEmailHeaderInjectionIsRejected(): void
    {
        $input = $this->validSubmission();

        $input['Email'] =
            "test@example.com\r\nBcc: attacker@example.com";

        $result = $this->validator->validate($input);

        self::assertFalse($result['valid']);
        self::assertArrayHasKey('Email', $result['errors']);
    }

    private function validSubmission(): array
    {
        return [
            'FullName'  => 'Joe Bloggs',
            'Telephone' => '01234 567890',
            'Mobile'    => '',
            'Email'     => 'joe@example.com',
            'Message'   => 'This is a test enquiry.',
        ];
    }
}