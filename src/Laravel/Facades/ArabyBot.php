<?php

declare(strict_types=1);

namespace ArabyBot\Laravel\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * `ArabyBot::whatsapp()->sendTemplate([...])`, `ArabyBot::otp()->send([...])`, `ArabyBot::store()->orders()`.
 *
 * @method static \ArabyBot\Resources\WhatsApp whatsapp()
 * @method static \ArabyBot\Resources\Otp otp()
 * @method static \ArabyBot\Resources\Store store()
 *
 * @see \ArabyBot\ArabyBot
 */
class ArabyBot extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \ArabyBot\ArabyBot::class;
    }
}
