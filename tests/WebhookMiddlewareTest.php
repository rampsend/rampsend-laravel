<?php

declare(strict_types=1);

namespace Rampsend\Laravel\Tests;

use Illuminate\Support\Facades\Route;
use Rampsend\Laravel\Http\Middleware\VerifyRampsendWebhook;
use Rampsend\Webhook;

final class WebhookMiddlewareTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        $router->post('/hooks', fn (\Illuminate\Http\Request $r) => response()->json(['type' => $r->attributes->get(VerifyRampsendWebhook::EVENT_ATTRIBUTE)['type']]))
            ->middleware('rampsend.webhook');
    }

    private function deliver(string $body, array $headers)
    {
        $server = [];
        foreach ($headers as $k => $v) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $k))] = $v;
        }
        $server['CONTENT_TYPE'] = 'application/json';

        return $this->call('POST', '/hooks', [], [], [], $server, $body);
    }

    public function testValidDeliveryPasses(): void
    {
        $body = '{"type":"email.delivered","data":{}}';
        $this->deliver($body, Webhook::sign($body, self::SECRET, 'evt_1'))->assertOk()->assertJson(['type' => 'email.delivered']);
    }

    public function testTamperedDeliveryRefusedGenerically(): void
    {
        $body = '{"type":"email.delivered","data":{}}';
        $res = $this->deliver('{"type":"email.bounced","data":{}}', Webhook::sign($body, self::SECRET, 'evt_1'));
        $res->assertStatus(400);
        self::assertSame('Invalid webhook.', $res->getContent());
    }

    public function testStaleDeliveryRefused(): void
    {
        $body = '{"type":"email.delivered"}';
        $this->deliver($body, Webhook::sign($body, self::SECRET, 'evt_1', time() - 3600))->assertStatus(400);
    }

    public function testUnsignedRefused(): void
    {
        $this->deliver('{"type":"x"}', [])->assertStatus(400);
    }

    public function testMissingSecretFailsClosed(): void
    {
        $this->app['config']->set('rampsend.webhook.secret', null);
        $body = '{"type":"email.delivered"}';
        $this->deliver($body, Webhook::sign($body, self::SECRET, 'evt_1'))->assertStatus(500);
    }
}
