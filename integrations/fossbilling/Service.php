<?php

declare(strict_types=1);

/**
 * ArabyBot WhatsApp notifications for FOSSBilling.
 *
 * @copyright ArabyBot (https://arabybot.com)
 * @license MIT
 */

namespace Box\Mod\Arabybot;

use Box\Mod\Arabybot\Lib\Messages;
use Box\Mod\Arabybot\Lib\Page;
use Box\Mod\Arabybot\Lib\Settings;

class Service implements \FOSSBilling\InjectionAwareInterface
{
    protected ?\Pimple\Container $di = null;

    public function setDi(\Pimple\Container $di): void
    {
        $this->di = $di;
    }

    public function getDi(): ?\Pimple\Container
    {
        return $this->di;
    }

    public function getModulePermissions(): array
    {
        return ['manage_settings' => []];
    }

    public function install(): void
    {
        $this->messages()->create();
    }

    public function uninstall(): void
    {
        $this->messages()->drop();
        $this->di['em']->getConnection()->executeStatement('DELETE FROM extension_meta WHERE extension = ?', [Settings::EXT]);
        $this->di['cache']->delete('config_' . Settings::EXT);
    }

    public function messages(): Messages
    {
        return new Messages($this->di);
    }

    public function page(): Page
    {
        return new Page($this->di);
    }

    public static function onAfterAdminInvoiceApprove(\Box_Event $event): void
    {
        self::queue($event, 'invoice_created');
    }

    public static function onAfterAdminInvoicePaymentReceived(\Box_Event $event): void
    {
        self::queue($event, 'invoice_paid');
    }

    public static function onAfterAdminOrderActivate(\Box_Event $event): void
    {
        self::queue($event, 'service_active', date('Ymd'));
    }

    public static function onAfterAdminOrderRenew(\Box_Event $event): void
    {
        self::queue($event, 'service_renewed', date('Ymd'));
    }

    public static function onAfterAdminOrderSuspend(\Box_Event $event): void
    {
        self::queue($event, 'service_suspended', date('Ymd'));
    }

    public static function onAfterAdminOrderUnsuspend(\Box_Event $event): void
    {
        self::queue($event, 'service_back', date('Ymd'));
    }

    public static function onAfterAdminReplyTicket(\Box_Event $event): void
    {
        // Answers in the same ten minutes are one message.
        self::queue($event, 'ticket_answered', (string) intdiv(time(), 600));
    }

    /** The FOSSBilling cron: look for dates that came, then send what waits. */
    public static function onAfterAdminCronRun(\Box_Event $event): void
    {
        self::safely($event, static function (self $service): void {
            $service->messages()->addDated();
            $service->messages()->run();
        });
    }

    private static function queue(\Box_Event $event, string $message, string $occasion = ''): void
    {
        self::safely($event, static fn (self $service): bool => $service->messages()->add($message, (int) ($event->getParameters()['id'] ?? 0), $occasion));
    }

    /** Whatever goes wrong here must not reach the payment, the order or the cron that called. */
    private static function safely(\Box_Event $event, callable $work): void
    {
        $di = $event->getDi();

        try {
            $work($di['mod_service']('arabybot'));
        } catch (\Throwable $e) {
            $di['logger']->error('ArabyBot WhatsApp: ' . $e->getMessage());
        }
    }
}
