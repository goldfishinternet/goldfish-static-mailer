<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Application
    |--------------------------------------------------------------------------
    */

    'app' => [
        'name' => 'Goldfish Static Mailer',
        'allowed_hostnames' => [
            'example.com',
            'www.example.com',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | SMTP
    |--------------------------------------------------------------------------
    */

    'transport' => [
        'driver'        => 'smtp', // smtp or sendmail
        'sendmail_path' => '/usr/sbin/sendmail',
    ],

    'smtp' => [
        'host'       => 'smtp.example.com',
        'port'       => 587,
        'encryption' => 'tls',
        'username'   => 'mailer@example.com',
        'password'   => '',
    ],

    /*
    |--------------------------------------------------------------------------
    | Email
    |--------------------------------------------------------------------------
    */

    'email' => [
        'from_address' => 'mailer@example.com',
        'from_name'    => 'Example Website',

        'recipients' => [
            'enquiries@example.com',
        ],

        // Optional blind-copy recipients. Keep this empty in production
        // unless every enquiry should also be copied to these addresses.
        'bcc' => [],

        'subject' => 'New Website Enquiry',
        'heading' => 'Website Enquiry',
    ],

    /*
    |--------------------------------------------------------------------------
    | Cloudflare Turnstile
    |--------------------------------------------------------------------------
    */

    'turnstile' => [
        'secret_key' => '',
        'action'     => 'contact',
        'timeout'    => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | Spam Protection
    |--------------------------------------------------------------------------
    */

    'honeypot' => [
        'field' => 'website',
    ],

    'rate_limit' => [
        'enabled'      => true,
        'max_attempts' => 5,
        'window'       => 900,
        'retention'    => 86400,
        'storage_path' => dirname(__DIR__) . '/storage',
    ],

    /*
    |--------------------------------------------------------------------------
    | Form Fields
    |--------------------------------------------------------------------------
    */

    'fields' => [

        'FullName' => [
            'label'      => 'Full Name',
            'type'       => 'text',
            'required'   => true,
            'max_length' => 255,
        ],

        'Telephone' => [
            'label'      => 'Telephone',
            'type'       => 'tel',
            'required'   => false,
            'max_length' => 20,
        ],

        'Mobile' => [
            'label'      => 'Mobile',
            'type'       => 'tel',
            'required'   => false,
            'max_length' => 20,
        ],

        'Email' => [
            'label'      => 'Email',
            'type'       => 'email',
            'required'   => true,
            'max_length' => 255,
        ],

        'Message' => [
            'label'      => 'Message',
            'type'       => 'textarea',
            'required'   => true,
            'max_length' => 5000,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Response Messages
    |--------------------------------------------------------------------------
    */

    'messages' => [
        'success' => 'Thank you. Your enquiry has been sent.',
        'error' => 'Unable to send your enquiry. Please try again later.',
        'validation' => 'Please check the information you have entered.',
        'verification' => 'Please complete the security verification.',
        'rate_limit' => 'Too many attempts. Please try again later.',
    ],

];
