# Goldfish Static Mailer

Goldfish Static Mailer is a small PHP contact-form endpoint for existing static websites.

It is designed for the sites I occasionally build or convert from obsolete or bloated CMS that are no longer used or unnecessary: a few HTML pages, a little CSS and JavaScript, and no need for a full CMS or application framework. I can add a real contact form without introducing a database, a user system, or a third-party form subscription. The website stays simple and static; this project provides the small PHP endpoint needed to validate the form, apply spam protection, and send the enquiry by email.

## What it provides

- JSON responses for an AJAX contact form
- Server-side validation for text, telephone, email, and textarea fields
- Cloudflare Turnstile verification, including hostname and action checks
- A honeypot field for quietly rejecting simple bots
- IP-based rate limiting backed by small files in `storage/`
- SMTP or local `sendmail` delivery through PHPMailer
- Configurable recipients, BCC recipients, subject, labels, fields, and messages
- Safe reply-to handling using the visitor's validated email address
- No database required

## When to use it

Use this when the front end is an existing small HTML site and the hosting account supports PHP. The form can live in the site you already have, while `contact.php` handles the submission on the server.

It is a good fit for brochure sites, tradespeople, local businesses, landing pages, and small marketing sites where the requirement is simply:

> “Give visitors a contact form and send the message to an inbox.”

It is not intended to be a complete CRM, a mailing-list system, or a replacement for a larger application. It also cannot run on a completely static host that does not execute PHP; in that case, use a hosted form endpoint or deploy this endpoint to PHP-capable hosting.

## Requirements

- PHP 8.3 or newer
- PHP extensions: `curl` and `mbstring`
- Composer
- A PHP-capable web host
- An SMTP account or a working local `sendmail` installation
- A Cloudflare Turnstile site key and secret key

## Quick setup

### 1. Install dependencies

From the project directory:

```bash
composer install --no-dev --optimize-autoloader
```

Keep the generated `vendor/` directory available on the server, or run Composer on the server during deployment.

### 2. Create the private configuration

Copy the example configuration:

```bash
cp config/config.example.php config/config.php
```

Edit `config/config.php` and set:

- `app.allowed_hostnames` to the real hostname(s) of the website
- `transport` and the SMTP or `sendmail` settings
- `email.from_address`, `email.from_name`, and `email.recipients`
- `turnstile.secret_key`
- The fields and messages you want to use

`config/config.php` is ignored by Git so credentials do not need to be committed.

### 3. Add the endpoint to the site

The simplest deployment is to make the endpoint available at a public URL such as:

```text
/api/contact.php
```

For example, the included example endpoint is only a small wrapper around the main handler:

```php
<?php

require dirname(__DIR__, 3) . '/public/contact.php';
```

Copy or adapt that wrapper to the location used by your website. Make sure the relative path points back to this project's `public/contact.php`.

### 4. Add the form fields

The names in the HTML form must match the keys in `config/config.php`:

```html
<form id="contact-form" action="/api/contact.php" method="post">
    <input name="FullName" type="text" required>
    <input name="Email" type="email" required>
    <textarea name="Message" required></textarea>

    <!-- Keep this field empty and visually hidden with CSS. -->
    <input name="website" type="text" tabindex="-1" autocomplete="off">

    <div class="cf-turnstile"
         data-sitekey="YOUR_TURNSTILE_SITE_KEY"
         data-action="contact"></div>

    <button type="submit">Send enquiry</button>
</form>
```

Load the Turnstile script on the page:

```html
<script src="https://challenges.cloudflare.com/turnstile/v0/api.js"
        async defer></script>
```

The included files in [`examples/basic/`](examples/basic/) show a complete form and a small `fetch()`-based submission script.

## Mail transport

The default configuration uses authenticated SMTP:

```php
'transport' => [
    'driver' => 'smtp',
],
```

Set the SMTP host, port, encryption (`tls` or `ssl`), username, and password in the `smtp` section.

On a server with a configured local mail transfer agent, use:

```php
'transport' => [
    'driver' => 'sendmail',
    'sendmail_path' => '/usr/sbin/sendmail',
],
```

SMTP is usually the easier choice on modern shared hosting and gives better control over delivery credentials and sender reputation.

## Spam and abuse protections

The endpoint applies these checks before sending:

1. Only `POST` requests are accepted.
2. Oversized requests are rejected.
3. Requests are rate-limited by IP address.
4. A filled honeypot field is treated as a successful submission without sending mail.
5. Turnstile verifies the token with Cloudflare.
6. The Turnstile response hostname and action must match the configured values.
7. Every configured field is validated and length-limited server-side.

These protections reduce common automated abuse, but they do not guarantee delivery or eliminate all spam. Keep the endpoint behind HTTPS, use a strong SMTP password, and monitor the mailbox and server logs after launch.

## Configuration notes

The default form fields are `FullName`, `Telephone`, `Mobile`, `Email`, and `Message`. Each field can define:

- `label`
- `type`: `text`, `tel`, `email`, or `textarea`
- `required`
- `max_length`

Recipients are configured separately from the visitor's reply address:

```php
'email' => [
    'from_address' => 'mailer@example.com',
    'from_name' => 'Example Website',
    'recipients' => [
        'enquiries@example.com',
    ],
    'bcc' => [],
],
```

The visitor's email is used as `Reply-To`; it is not used as the sender address. This avoids a common deliverability and spoofing problem.

## Testing

Install development dependencies and run PHPUnit:

```bash
composer install
vendor/bin/phpunit
```

Before going live, submit the form from the real website and confirm that:

- the Turnstile hostname matches the live domain;
- the message arrives at every configured recipient;
- replying to the email goes to the visitor;
- repeated submissions eventually receive the rate-limit response; and
- `storage/` is writable by PHP but is not publicly browsable.

## Project structure

```text
src/                  Core validation, spam protection, and mail classes
public/contact.php    Main JSON contact endpoint
config/config.example.php
                      Safe configuration template
examples/basic/       Complete HTML, CSS, JavaScript, and endpoint example
tests/                PHPUnit tests
storage/              Runtime rate-limit data
```

## License

This project is currently marked as proprietary in `composer.json`. Confirm the intended license before distributing it outside your own projects.
