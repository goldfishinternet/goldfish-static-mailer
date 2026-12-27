<?php

declare(strict_types=1);

use Goldfish\StaticMailer\MailHandler;
use Goldfish\StaticMailer\Validator;
use Goldfish\StaticMailer\Turnstile;
use Goldfish\StaticMailer\RateLimiter;

// Response headers
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

// Never expose PHP errors to visitors
ini_set('display_errors', '0');

/**
 * Return a JSON response and terminate.
 */
function respond(
    int $status,
    bool $success,
    string $message,
    array $errors = []
): never {
    http_response_code($status);

    $response = [
        'success' => $success,
        'message' => $message,
    ];

    if ($errors !== []) {
        $response['errors'] = $errors;
    }

    echo json_encode(
        $response,
        JSON_UNESCAPED_UNICODE
        | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

// Only accept POST requests
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {

    header('Allow: POST');

    respond(
        405,
        false,
        'Method not allowed.'
    );
}

// Reject excessively large requests
if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 65536) {

    respond(
        413,
        false,
        'Your submission is too large.'
    );
}

// Application location
$basePath = dirname(__DIR__);

$config = [];

try {

    require $basePath . '/vendor/autoload.php';

    $config = require $basePath . '/config/config.php';

    if (isset($emailOverrides) && is_array($emailOverrides)) {
        $config['email'] = array_replace(
            $config['email'],
            $emailOverrides
        );
    }

    $messages = $config['messages'];

    // Visitor IP address
    $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '';

    // Rate limiting
    $rateLimiter = new RateLimiter($config);

    if (!$rateLimiter->allow($ipAddress)) {

        respond(
            429,
            false,
            $messages['rate_limit']
        );
    }

    // Honeypot protection
    $honeypotField = $config['honeypot']['field']
        ?? 'website';

    $honeypot = $_POST[$honeypotField] ?? '';

    if (!is_string($honeypot) || $honeypot !== '') {

        // Pretend the submission succeeded
        respond(
            200,
            true,
            $messages['success']
        );
    }

    // Validate submitted fields
    $validator = new Validator($config);

    $result = $validator->validate($_POST);

    if (!$result['valid']) {

        respond(
            422,
            false,
            $messages['validation'],
            $result['errors']
        );
    }

    // Cloudflare Turnstile verification
    $turnstile = new Turnstile($config);

    $token = $_POST['cf-turnstile-response'] ?? '';

    if (
        !is_string($token)
        || !$turnstile->verify($token, $ipAddress)
    ) {

        respond(
            403,
            false,
            $messages['verification']
        );
    }

    // Send enquiry
    $mailer = new MailHandler($config);

    if (!$mailer->send($result['fields'])) {

        throw new RuntimeException(
            'Mail transmission failed.'
        );
    }

    // Successful submission
    respond(
        200,
        true,
        $messages['success']
    );

} catch (Throwable $exception) {

    // Log the exception type only.
    // Avoid logging credentials or enquiry contents.
    error_log(
        '[Goldfish Static Mailer] '
        . get_class($exception)
        . ': '
        . $exception->getMessage()
    );

    respond(
        500,
        false,
        $config['messages']['error']
        ?? 'Unable to send your enquiry. Please try again later.'
    );
}