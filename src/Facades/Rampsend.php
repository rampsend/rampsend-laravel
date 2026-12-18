<?php

declare(strict_types=1);

namespace Rampsend\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use Rampsend\Client;

/**
 * The Rampsend client as a facade. Each API resource is reachable as a static call:
 *
 *     Rampsend::emails()->send([...]);
 *     Rampsend::domains()->list();
 *
 * `Rampsend::client()` returns the client itself.
 *
 * @method static \Rampsend\Generated\Resource\Emails emails()
 * @method static \Rampsend\Generated\Resource\Profiles profiles()
 * @method static \Rampsend\Generated\Resource\Events events()
 * @method static \Rampsend\Generated\Resource\Lists lists()
 * @method static \Rampsend\Generated\Resource\Domains domains()
 * @method static \Rampsend\Generated\Resource\Webhooks webhooks()
 * @method static string|null lastRequestId()
 *
 * @see Client
 */
final class Rampsend extends Facade
{
    public static function client(): Client
    {
        /** @var Client */
        return static::getFacadeRoot();
    }

    /** @param array<mixed> $args */
    public static function __callStatic($method, $args)
    {
        $root = static::getFacadeRoot();
        if ($args === [] && $root instanceof Client && property_exists($root, $method)) {
            return $root->{$method};
        }

        return parent::__callStatic($method, $args);
    }

    protected static function getFacadeAccessor(): string
    {
        return Client::class;
    }
}
