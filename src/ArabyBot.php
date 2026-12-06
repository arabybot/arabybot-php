<?php

declare(strict_types=1);

namespace ArabyBot;

use ArabyBot\Http\Transport;
use ArabyBot\Resources\Otp;
use ArabyBot\Resources\Store;
use ArabyBot\Resources\WhatsApp;

/**
 * The ArabyBot client: `$arabybot->whatsapp`, `$arabybot->otp` and `$arabybot->store`.
 *
 * ```php
 * $arabybot = new ArabyBot\ArabyBot([
 *     'send_key'       => getenv('ARABYBOT_SEND_KEY'),        // abk_…
 *     'otp_public_key' => getenv('ARABYBOT_OTP_PUBLIC_KEY'),  // ab_otp_…
 *     'otp_secret'     => getenv('ARABYBOT_OTP_SECRET'),      // sk_otp_…
 *     'store_key'      => getenv('ARABYBOT_STORE_KEY'),       // abst_…
 * ]);
 * ```
 */
final class ArabyBot
{
    public const VERSION = '1.0.0';

    public const DEFAULT_BASE_URL = 'https://app.arabybot.com';

    /** @var WhatsApp */
    public $whatsapp;

    /** @var Otp */
    public $otp;

    /** @var Store */
    public $store;

    /**
     * @param array{
     *     send_key?: string|null,
     *     store_key?: string|null,
     *     otp_public_key?: string|null,
     *     otp_secret?: string|null,
     *     base_url?: string,
     *     timeout?: int,
     *     max_retries?: int,
     *     max_retry_wait?: int,
     *     app_info?: string,
     *     http?: callable,
     *     sleep?: callable
     * } $options keys default to the ARABYBOT_* environment variables; timeout in milliseconds (30000),
     *   max_retries (2), max_retry_wait in seconds (60), app_info is added to the User-Agent
     */
    public function __construct(array $options = [])
    {
        $transport = new Transport($options);

        $this->whatsapp = new WhatsApp($transport, self::option($options, 'send_key', 'ARABYBOT_SEND_KEY'));
        $this->otp      = new Otp(
            $transport,
            self::option($options, 'otp_public_key', 'ARABYBOT_OTP_PUBLIC_KEY'),
            self::option($options, 'otp_secret', 'ARABYBOT_OTP_SECRET')
        );
        $this->store = new Store($transport, self::option($options, 'store_key', 'ARABYBOT_STORE_KEY'));
    }

    /** The WhatsApp send API (also reachable as the `whatsapp` property). */
    public function whatsapp(): WhatsApp
    {
        return $this->whatsapp;
    }

    /** Verification codes over WhatsApp (also the `otp` property). */
    public function otp(): Otp
    {
        return $this->otp;
    }

    /** The store API (also the `store` property). */
    public function store(): Store
    {
        return $this->store;
    }

    /**
     * @param array<string, mixed> $options
     */
    private static function option(array $options, string $name, string $env): ?string
    {
        $value = $options[$name] ?? null;
        if ($value === null || $value === '') {
            $value = getenv($env);
        }

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
