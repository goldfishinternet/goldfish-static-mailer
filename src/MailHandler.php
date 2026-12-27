<?php

declare(strict_types=1);

namespace Goldfish\StaticMailer;

use InvalidArgumentException;
use PHPMailer\PHPMailer\PHPMailer;

final class MailHandler
{
    private readonly PHPMailer $mail;

    public function __construct(
        private readonly array $config,
        ?PHPMailer $mail = null
    ) {
        $this->mail = $mail ?? new PHPMailer(true);
    }

    public function send(array $fields): bool
    {
        $email = $this->config['email'];
        $transport = $this->config['transport'];

        $mail = $this->mail;

        // Reset previous message state
        $mail->clearAllRecipients();
        $mail->clearReplyTos();
        $mail->clearAttachments();
        $mail->clearCustomHeaders();

        $mail->Timeout = 15;
        $mail->SMTPDebug = 0;

        //$mail->Debugoutput = static function (
        //    string $message,
        //    int $level
        //): void {
        //    error_log('[SMTP ' . $level . '] ' . $message);
        //};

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
                        'Unsupported SMTP encryption.'
                    ),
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

        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->isHTML(false);

        $mail->setFrom(
            $email['from_address'],
            $email['from_name']
        );

        foreach ($email['recipients'] as $recipient) {
            $mail->addAddress($recipient);
        }

        foreach ($email['bcc'] ?? [] as $recipient) {
            $mail->addBCC($recipient);
        }

        $mail->addReplyTo(
            $fields['Email'],
            $fields['FullName']
        );

        $mail->Subject = $email['subject'];
        $mail->Body = $this->buildBody($fields);

        return $mail->send();
    }

    private function buildBody(array $fields): string
    {
        $email = $this->config['email'];

        $lines = [
            $email['heading'] ?? 'Website Enquiry',
            str_repeat('-', 40),
            '',
        ];

        foreach ($this->config['fields'] as $name => $settings) {

            $value = trim($fields[$name] ?? '');

            if ($value === '') {
                continue;
            }

            $lines[] = $settings['label'] ?? $name;
            $lines[] = $value;
            $lines[] = '';
        }

        $lines[] = str_repeat('-', 40);
        $lines[] = 'Submitted: ' . gmdate('Y-m-d H:i:s') . ' UTC';

        return implode("\n", $lines);
    }
}
