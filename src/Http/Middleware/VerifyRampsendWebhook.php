<?php

declare(strict_types=1);

namespace Rampsend\Laravel\Http\Middleware;

use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Http\Request;
use Rampsend\Exception\WebhookVerificationException;
use Rampsend\Webhook;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a request through only when it is a correctly signed, fresh Rampsend webhook delivery.
 * The verified event is available as `$request->attributes->get('rampsend_event')`.
 *
 *     Route::post('/webhooks/rampsend', WebhookController::class)->middleware('rampsend.webhook');
 *
 * Exclude the route from CSRF protection. Failures answer 400 with a generic message.
 */
final class VerifyRampsendWebhook
{
    public const EVENT_ATTRIBUTE = 'rampsend_event';

    public function __construct(private readonly Repository $config)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $secret = $this->config->get('rampsend.webhook.secret');
        if (!is_string($secret) || $secret === '') {
            // Fail closed: without a secret nothing can be verified.
            return new Response('Webhook verification is not configured.', 500, ['Content-Type' => 'text/plain']);
        }
        $tolerance = (int) $this->config->get('rampsend.webhook.tolerance', Webhook::DEFAULT_TOLERANCE);

        try {
            $event = Webhook::verify($request->getContent(), $request->headers->all(), $secret, max(1, $tolerance));
        } catch (WebhookVerificationException) {
            return new Response('Invalid webhook.', 400, ['Content-Type' => 'text/plain']);
        }

        $request->attributes->set(self::EVENT_ATTRIBUTE, $event);

        return $next($request);
    }
}
