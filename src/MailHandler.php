<?php

declare(strict_types=1);

namespace Goldfish\StaticMailer;

use PHPMailer\PHPMailer\PHPMailer;
use InvalidArgumentException;

final class MailHandler
{
    public function __construct(
        private readonly array $config
    ) {
    }

    public function send(array $fields): bool
    {
        $email = $this->config['email'];

        $mail = new PHPMailer(true);

        // Mail transport configuration
        $transport = $this->config['transport'];

        $mail->Timeout = 15;
        $mail->SMTPDebug = 0;

        switch ($transport['driver']) {

            case 'smtp':

                $smtp = $this->config['smtp'];

                $mail->isSMTP();
                $mail->Host = $smtp['host'];
                $mail->Port = (int) $smtp['port'];
                $mail->SMTPAuth = true;
                $mail->Username = $smtp['username'];
                $mail->Password = $smtp['password'];

                $mail->SMTPSecure = match ($smtp['encryption']) {
                    'tls' => PHPMailer::ENCRYPTION_STARTTLS,
                    'ssl' => PHPMailer::ENCRYPTION_SMTPS,
                    default => throw new InvalidArgumentException(
                        'Invalid SMTP encryption setting.'
                    )
                };

                break;

            case 'sendmail':

                $mail->isSendmail();
                $mail->Sendmail = $transport['sendmail_path']
                    ?? '/usr/sbin/sendmail';

                break;

            default:

                throw new InvalidArgumentException(
                    'Unsupported mail transport.'
                );
        }

        // Message configuration
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->isHTML(false);

        // Fixed sender
        $mail->setFrom(
            $email['from_address'],
            $email['from_name']
        );

        // Fixed recipients
        foreach ($email['recipients'] as $recipient) {
            $mail->addAddress($recipient);
        }

        // Visitor's email address for replies
        $mail->addReplyTo(
            $fields['Email'],
            $fields['FullName']
        );

        // Fixed subject
        $mail->Subject = $email['subject'];

        // Construct message
        $mail->Body = $this->buildBody($fields);

        return $mail->send();
    }

    private function buildBody(array $fields): string
    {
        $lines = [
            $this->config['email']['heading']
            ?? 'Website Enquiry',
            str_repeat('-', 40),
            ''
        ];

        foreach ($this->config['fields'] as $name => $field) {
            $value = trim((string) ($fields[$name] ?? ''));

            if ($value === '') {
                continue;
            }

            $label = $field['label'] ?? $name;

            $lines[] = $label . ':';
            $lines[] = $value;
            $lines[] = '';
        }

        $lines[] = str_repeat('-', 40);
        $lines[] = 'Sent: ' . gmdate('Y-m-d H:i:s') . ' UTC';

        return implode("\n", $lines);
    }
}