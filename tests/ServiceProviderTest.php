<?php

declare(strict_types=1);

namespace Rampsend\Laravel\Tests;

use Rampsend\Client;
use Rampsend\Laravel\Facades\Rampsend;

final class ServiceProviderTest extends TestCase
{
    public function testClientIsASingletonFromConfig(): void
    {
        $a = $this->app->make(Client::class);
        self::assertSame($a, $this->app->make('rampsend'));
        self::assertSame(Client::DEFAULT_BASE_URL, $a->baseUrl());
    }

    public function testFacadeReachesResources(): void
    {
        $this->fakeApi();
        self::assertSame($this->app->make(Client::class), Rampsend::client());
        Rampsend::domains()->list();
        self::assertStringEndsWith('/domains', TestCase::$requests[0]->url);
        self::assertSame('Bearer ' . self::KEY, TestCase::$requests[0]->header('authorization'));
    }

    public function testKeyNeverInContainerDumps(): void
    {
        $client = $this->app->make(Client::class);
        self::assertStringNotContainsString(self::KEY, print_r($client, true));
    }

    public function testConfigBaseUrlMustBeHttps(): void
    {
        $this->app['config']->set('rampsend.base_url', 'http://api.example.com');
        $this->app->forgetInstance(Client::class);
        $this->expectException(\Rampsend\Exception\InvalidArgumentException::class);
        $this->app->make(Client::class);
    }
}
