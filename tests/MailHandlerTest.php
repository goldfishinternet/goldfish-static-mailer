<?php

declare(strict_types=1);

use Goldfish\StaticMailer\MailHandler;
use PHPMailer\PHPMailer\PHPMailer;
use PHPUnit\Framework\TestCase;

final class MailHandlerTest extends TestCase
{
    private array $config;
    private PHPMailer $mail;

    protected function setUp(): void
    {
        $this->config = require dirname(__DIR__)
            . '/config/config.example.php';

        $this->config['transport']['driver'] = 'sendmail';

        $this->config['email'] = [
            'from_address' => 'mailer@example.com',
            'from_name'    => 'Example Website',
            'recipients'   => ['enquiries@example.com'],
            'bcc'          => [],
            'subject'      => 'New Website Enquiry',
            'heading'      => 'Website Enquiry',
        ];

        $this->mail = $this->getMockBuilder(PHPMailer::class)
            ->setConstructorArgs([true])
            ->onlyMethods(['send'])
            ->getMock();
    }

    public function testSuccessfulTransmission(): void
    {
        $this->mail->expects(self::once())
            ->method('send')
            ->willReturn(true);

        $handler = $this->createHandler();

        self::assertTrue(
            $handler->send($this->validSubmission())
        );
    }

    public function testFailedTransmission(): void
    {
        $this->mail->expects(self::once())
            ->method('send')
            ->willReturn(false);

        $handler = $this->createHandler();

        self::assertFalse(
            $handler->send($this->validSubmission())
        );
    }

    public function testConfiguredSenderIsUsed(): void
    {
        $this->sendTestMessage();

        self::assertSame(
            'mailer@example.com',
            $this->mail->From
        );

        self::assertSame(
            'Example Website',
            $this->mail->FromName
        );
    }

    public function testConfiguredRecipientIsUsed(): void
    {
        $this->sendTestMessage();

        $recipients = $this->mail->getToAddresses();

        self::assertCount(1, $recipients);

        self::assertSame(
            'enquiries@example.com',
            $recipients[0][0]
        );
    }

    public function testMultipleRecipientsAreSupported(): void
    {
        $this->config['email']['recipients'] = [
            'enquiries@example.com',
            'office@example.com',
        ];

        $this->sendTestMessage();

        self::assertCount(
            2,
            $this->mail->getToAddresses()
        );
    }

    public function testConfiguredBccRecipientsAreUsed(): void
    {
        $this->config['email']['bcc'] = [
            'test@example.com',
            'audit@example.com',
        ];

        $this->sendTestMessage();

        $bcc = $this->mail->getBccAddresses();

        self::assertCount(2, $bcc);
        self::assertSame('test@example.com', $bcc[0][0]);
        self::assertSame('audit@example.com', $bcc[1][0]);
    }

    public function testVisitorIsUsedAsReplyTo(): void
    {
        $this->sendTestMessage();

        $replyTo = array_values(
            $this->mail->getReplyToAddresses()
        );

        self::assertCount(1, $replyTo);

        self::assertSame(
            'joe@example.com',
            $replyTo[0][0]
        );

        self::assertSame(
            'Joe Bloggs',
            $replyTo[0][1]
        );
    }

    public function testConfiguredSubjectIsUsed(): void
    {
        $this->sendTestMessage();

        self::assertSame(
            'New Website Enquiry',
            $this->mail->Subject
        );
    }

    public function testMessageBodyContainsSubmittedFields(): void
    {
        $this->sendTestMessage();

        self::assertStringContainsString(
            'Joe Bloggs',
            $this->mail->Body
        );

        self::assertStringContainsString(
            'joe@example.com',
            $this->mail->Body
        );

        self::assertStringContainsString(
            'This is a test enquiry.',
            $this->mail->Body
        );
    }

    public function testEmptyOptionalFieldsAreOmitted(): void
    {
        $this->sendTestMessage();

        self::assertStringNotContainsString(
            $this->config['fields']['Mobile']['label'],
            $this->mail->Body
        );
    }

    public function testUnexpectedFieldsAreIgnored(): void
    {
        $input = $this->validSubmission();

        $input['recipient'] = 'attacker@example.com';
        $input['subject'] = 'Unexpected subject';

        $this->sendTestMessage($input);

        self::assertStringNotContainsString(
            'attacker@example.com',
            $this->mail->Body
        );

        self::assertSame(
            'New Website Enquiry',
            $this->mail->Subject
        );

        self::assertCount(
            1,
            $this->mail->getToAddresses()
        );
    }

    public function testMessageUsesPlainTextAndUtf8(): void
    {
        $this->sendTestMessage();

        self::assertSame(
            PHPMailer::CHARSET_UTF8,
            $this->mail->CharSet
        );

        self::assertSame(
            PHPMailer::CONTENT_TYPE_PLAINTEXT,
            $this->mail->ContentType
        );
    }

    public function testSendmailTransportIsConfigured(): void
    {
        $this->config['transport']['sendmail_path'] =
            '/usr/sbin/sendmail';

        $this->sendTestMessage();

        self::assertSame(
            'sendmail',
            $this->mail->Mailer
        );

        self::assertSame(
            '/usr/sbin/sendmail',
            $this->mail->Sendmail
        );
    }

    public function testSmtpTransportIsConfigured(): void
    {
        $this->config['transport']['driver'] = 'smtp';

        $this->config['smtp'] = [
            'host'       => 'smtp.example.com',
            'port'       => 587,
            'encryption' => 'tls',
            'username'   => 'mailer@example.com',
            'password'   => 'test-password',
        ];

        $this->sendTestMessage();

        self::assertSame('smtp', $this->mail->Mailer);
        self::assertSame('smtp.example.com', $this->mail->Host);
        self::assertSame(587, $this->mail->Port);
        self::assertTrue($this->mail->SMTPAuth);

        self::assertSame(
            PHPMailer::ENCRYPTION_STARTTLS,
            $this->mail->SMTPSecure
        );

        self::assertSame(
            'mailer@example.com',
            $this->mail->Username
        );
    }

    public function testUnsupportedTransportThrowsException(): void
    {
        $this->config['transport']['driver'] = 'invalid';

        $this->mail->expects(self::never())
            ->method('send');

        $this->expectException(
            InvalidArgumentException::class
        );

        $this->createHandler()->send(
            $this->validSubmission()
        );
    }

    public function testUnsupportedEncryptionThrowsException(): void
    {
        $this->config['transport']['driver'] = 'smtp';
        $this->config['smtp']['encryption'] = 'invalid';

        $this->mail->expects(self::never())
            ->method('send');

        $this->expectException(
            InvalidArgumentException::class
        );

        $this->createHandler()->send(
            $this->validSubmission()
        );
    }

    public function testRepeatedMessagesDoNotAccumulateReplyTos(): void
    {
        $this->mail->expects(self::exactly(2))
            ->method('send')
            ->willReturn(true);

        $handler = $this->createHandler();

        $handler->send($this->validSubmission());

        $input = $this->validSubmission();

        $input['Email'] = 'jane@example.com';
        $input['FullName'] = 'Jane Bloggs';

        $handler->send($input);

        $replyTo = array_values(
            $this->mail->getReplyToAddresses()
        );

        self::assertCount(1, $replyTo);

        self::assertSame(
            'jane@example.com',
            $replyTo[0][0]
        );
    }

    private function createHandler(): MailHandler
    {
        return new MailHandler(
            $this->config,
            $this->mail
        );
    }

    private function sendTestMessage(?array $input = null): void
    {
        $this->mail->expects(self::once())
            ->method('send')
            ->willReturn(true);

        $this->createHandler()->send(
            $input ?? $this->validSubmission()
        );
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
