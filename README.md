# Rampsend for Laravel

Send Laravel mail through Rampsend, call the Rampsend API from a facade, and verify webhook deliveries with one middleware. Built on [`rampsend/rampsend-php`](https://github.com/rampsend/rampsend-php).

Laravel 10, 11 or 12 and PHP 8.2 or newer.

## Install

```bash
composer require rampsend/rampsend-laravel
```

The package registers itself. Add your API key (Developers → API keys) to `.env`:

```dotenv
RAMPSEND_API_KEY=rs_live_...
```

To change the defaults, publish the config file:

```bash
php artisan vendor:publish --tag=rampsend-config
```

## Send Laravel mail through Rampsend

Add a mailer in `config/mail.php`:

```php
'mailers' => [
    'rampsend' => [
        'transport' => 'rampsend',
    ],
    // …
],
```

and make it the default (`MAIL_MAILER=rampsend`), or pick it per message with `Mail::mailer('rampsend')`. Mailables, notifications and `Mail::raw()` then send through the API. The from address must be on a domain verified in Rampsend.

What is passed on: from, to, cc, bcc, reply-to, subject, HTML and text bodies, attachments (inline images keep their content id), custom headers, and tags: `MetadataHeader('order', '1042')` becomes the tag `order=1042` and `TagHeader('welcome')` becomes `welcome=true`. Messages with several from addresses, a `Sender` or a `Return-Path` header are refused with a clear error instead of being changed silently. After sending, the message id is Rampsend's email id.

## Use the API

```php
use Rampsend\Laravel\Facades\Rampsend;

Rampsend::emails()->send([
    'from' => 'Acme <hello@acme.com>',
    'to' => 'ada@example.com',
    'subject' => 'Your receipt',
    'html' => '<p>Thanks for your order.</p>',
]);

Rampsend::profiles()->upsert(['email' => 'ada@example.com', 'first_name' => 'Ada']);
```

Or type-hint `Rampsend\Client` anywhere the container resolves dependencies. Errors, retries, idempotency and pagination work as described in the PHP library's README.

## Verify webhooks

Add the endpoint's signing secret to `.env`:

```dotenv
RAMPSEND_WEBHOOK_SECRET=whsec_...
```

Protect the route with the `rampsend.webhook` middleware and exclude it from CSRF protection:

```php
Route::post('/webhooks/rampsend', function (Illuminate\Http\Request $request) {
    $event = $request->attributes->get('rampsend_event');

    if ($event['type'] === 'email.bounced') {
        // …
    }

    return response()->noContent();
})->middleware('rampsend.webhook');
```

Requests that aren't correctly signed, or whose timestamp is more than five minutes off, get a 400 with no details. Without a configured secret the middleware answers 500 for every request, so a missing secret is never mistaken for a valid delivery.

## Security

- The API key is read from configuration only; it never appears in errors, logs or dumps of the client.
- Keep keys on the server: never pass them to views, JavaScript or mobile apps.
- The webhook middleware verifies the raw body, refuses stale or future deliveries, and fails closed without a secret. Store the event id to drop repeats.

## Development

```bash
composer install
composer test
```

## License

MIT, see [LICENSE](LICENSE).

## About this repository

This repository is a read-only mirror. The Rampsend for Laravel is developed in Rampsend's main
repository and copied here automatically on every change, so the code you see is exactly what
we ship. Generated folders are written from the Rampsend API description (`spec/` when present);
please don't edit them by hand.

- **Bugs and ideas:** open an issue here. We read every one.
- **Pull requests:** welcome as a way to show a fix. We port it into the main repository and
  credit you; the pull request itself is then closed, because the next sync would overwrite it.
- **Security issues:** never open a public issue. See [SECURITY.md](SECURITY.md).
