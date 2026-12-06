<?php

declare(strict_types=1);

namespace ArabyBot\Laravel\Notifications;

use ArabyBot\ArabyBot;
use ArabyBot\ArabyBotException;

/**
 * Laravel notification channel: `via()` returns `['arabybot']` (or `[ArabyBotChannel::class]`), the notification has
 * `toArabyBot($notifiable)` returning an {@see ArabyBotMessage}, and the notifiable answers its WhatsApp number with
 * `routeNotificationForArabybot()` (or `routeNotificationForWhatsapp()`, or a `phone` attribute).
 */
final class ArabyBotChannel
{
    /** @var ArabyBot */
    private $arabybot;

    /** @var string|null */
    private $from;

    public function __construct(ArabyBot $arabybot, ?string $from = null)
    {
        $this->arabybot = $arabybot;
        $this->from     = $from;
    }

    /**
     * @param object $notifiable
     * @param object $notification
     *
     * @return array<string, mixed>|null the send API answer (id, status, duplicate), or null when there is nobody to send to
     *
     * @throws ArabyBotException
     */
    public function send($notifiable, $notification): ?array
    {
        if (! method_exists($notification, 'toArabyBot')) {
            throw new ArabyBotException(get_class($notification) . ' has no toArabyBot($notifiable) method.', 'BAD_NOTIFICATION');
        }
        $message = $notification->toArabyBot($notifiable);
        if (is_string($message)) {
            $message = ArabyBotMessage::text($message);
        }
        if (! $message instanceof ArabyBotMessage) {
            throw new ArabyBotException('toArabyBot() must return an ArabyBotMessage or a string.', 'BAD_NOTIFICATION');
        }

        $body = $message->toArray((string) $this->route($notifiable, $notification), $this->from);
        if (trim((string) $body['to']) === '') {
            return null;
        }

        return $message->isTemplate()
            ? $this->arabybot->whatsapp->sendTemplate($body)
            : $this->arabybot->whatsapp->sendText($body);
    }

    /**
     * @param object $notifiable
     * @param object $notification
     */
    private function route($notifiable, $notification): ?string
    {
        if (method_exists($notifiable, 'routeNotificationFor')) {
            // Notification::route('arabybot', '9665…') or Notification::route(ArabyBotChannel::class, '9665…')
            foreach (['arabybot', self::class, 'whatsapp'] as $name) {
                $to = $notifiable->routeNotificationFor($name, $notification);
                if (is_string($to) && $to !== '') {
                    return $to;
                }
            }
        }
        foreach (['routeNotificationForArabybot', 'routeNotificationForWhatsapp'] as $method) {
            if (method_exists($notifiable, $method)) {
                $to = $notifiable->{$method}($notification);
                if (is_string($to) && $to !== '') {
                    return $to;
                }
            }
        }
        foreach (['whatsapp', 'phone'] as $attribute) {
            $to = $notifiable->{$attribute} ?? null;
            if (is_scalar($to) && (string) $to !== '') {
                return (string) $to;
            }
        }

        return null;
    }
}
