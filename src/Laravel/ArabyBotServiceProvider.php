<?php

declare(strict_types=1);

namespace ArabyBot\Laravel;

use ArabyBot\ArabyBot;
use ArabyBot\Laravel\Notifications\ArabyBotChannel;
use Illuminate\Support\ServiceProvider;

/**
 * Registered on its own by Laravel's package discovery.
 *
 * - `ArabyBot\ArabyBot` is a singleton built from config/arabybot.php (or the ARABYBOT_* variables);
 * - the `ArabyBot` facade;
 * - the notification channel, usable as `'arabybot'` or `ArabyBotChannel::class` in a notification's via().
 */
class ArabyBotServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/arabybot.php', 'arabybot');

        $this->app->singleton(ArabyBot::class, static function ($app): ArabyBot {
            $config = (array) $app['config']->get('arabybot', []);

            return new ArabyBot(array_filter([
                'send_key'       => $config['send_key'] ?? null,
                'otp_public_key' => $config['otp_public_key'] ?? null,
                'otp_secret'     => $config['otp_secret'] ?? null,
                'store_key'      => $config['store_key'] ?? null,
                'timeout'        => $config['timeout'] ?? null,
                'max_retries'    => $config['max_retries'] ?? null,
                'max_retry_wait' => $config['max_retry_wait'] ?? null,
                'base_url'       => $config['base_url'] ?? null,
                'app_info'       => 'laravel/' . $app->version(),
            ], static function ($v): bool {
                return $v !== null && $v !== '';
            }));
        });
        $this->app->alias(ArabyBot::class, 'arabybot');

        $this->app->singleton(ArabyBotChannel::class, static function ($app): ArabyBotChannel {
            return new ArabyBotChannel($app->make(ArabyBot::class), $app['config']->get('arabybot.from'));
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../../config/arabybot.php' => $this->app->configPath('arabybot.php'),
            ], 'arabybot-config');
        }

        $channels = 'Illuminate\Notifications\ChannelManager';
        if (class_exists($channels)) {
            $this->app->afterResolving($channels, static function ($manager, $app): void {
                $manager->extend('arabybot', static function () use ($app) {
                    return $app->make(ArabyBotChannel::class);
                });
            });
        }
    }
}
