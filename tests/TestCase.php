<?php

declare(strict_types=1);

namespace Rampsend\Laravel\Tests;

use Orchestra\Testbench\TestCase as Orchestra;
use Rampsend\Client;
use Rampsend\Laravel\RampsendServiceProvider;
use Rampsend\Transport\Request;
use Rampsend\Transport\Response;
use Rampsend\Transport\Transport;

abstract class TestCase extends Orchestra
{
    protected const KEY = 'rs_test_laravel_key';
    protected const SECRET = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';

    /** @var list<Request> */
    public static array $requests = [];
    /** @var list<Response> */
    public static array $responses = [];

    protected function getPackageProviders($app): array
    {
        return [RampsendServiceProvider::class];
    }

    protected function getPackageAliases($app): array
    {
        return ['Rampsend' => \Rampsend\Laravel\Facades\Rampsend::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('rampsend.api_key', self::KEY);
        $app['config']->set('rampsend.webhook.secret', self::SECRET);
        $app['config']->set('mail.default', 'rampsend');
        $app['config']->set('mail.mailers.rampsend', ['transport' => 'rampsend']);
        $app['config']->set('mail.from', ['address' => 'hello@acme.test', 'name' => 'Acme']);
    }

    /** Swap the real client for one that talks to a queue of canned answers. */
    protected function fakeApi(): void
    {
        self::$requests = [];
        self::$responses = [];
        $transport = new class () implements Transport {
            public function send(Request $request): Response
            {
                TestCase::$requests[] = $request;

                return array_shift(TestCase::$responses) ?? new Response(200, [], '{"id":"em_test","status":"queued","data":[]}');
            }
        };
        $this->app->instance(Client::class, new Client(self::KEY, ['transport' => $transport, 'max_retries' => 0]));
        $this->app->forgetInstance('mail.manager');
        $this->app->forgetInstance(\Illuminate\Mail\MailManager::class);
    }
}
