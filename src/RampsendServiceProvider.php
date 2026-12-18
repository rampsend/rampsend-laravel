<?php

declare(strict_types=1);

namespace Rampsend\Laravel;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Mail\MailManager;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Rampsend\Client;
use Rampsend\Laravel\Http\Middleware\VerifyRampsendWebhook;
use Rampsend\Laravel\Mail\RampsendTransport;

final class RampsendServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/rampsend.php', 'rampsend');

        $this->app->singleton(Client::class, static function (Application $app): Client {
            $config = $app['config']->get('rampsend', []);
            $options = [
                'timeout' => (float) ($config['timeout'] ?? 30),
                'max_retries' => (int) ($config['max_retries'] ?? 2),
            ];
            if (!empty($config['base_url'])) {
                $options['base_url'] = (string) $config['base_url'];
            }

            // An empty key falls through to the client's own check, which explains what's missing.
            $key = $config['api_key'] ?? null;

            return new Client(is_string($key) && $key !== '' ? $key : null, $options);
        });
        $this->app->alias(Client::class, 'rampsend');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/rampsend.php' => $this->app->configPath('rampsend.php')], 'rampsend-config');
        }

        $this->app->afterResolving(MailManager::class, function (MailManager $manager): void {
            $manager->extend('rampsend', fn (array $config) => new RampsendTransport($this->app->make(Client::class)));
        });
        if ($this->app->resolved(MailManager::class) || $this->app->resolved('mail.manager')) {
            $this->app->make(MailManager::class)->extend('rampsend', fn (array $config) => new RampsendTransport($this->app->make(Client::class)));
        }

        $this->app->afterResolving('router', static function (Router $router): void {
            $router->aliasMiddleware('rampsend.webhook', VerifyRampsendWebhook::class);
        });
        if ($this->app->resolved('router')) {
            $this->app->make('router')->aliasMiddleware('rampsend.webhook', VerifyRampsendWebhook::class);
        }
    }
}
