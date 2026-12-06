<?php

declare(strict_types=1);

namespace ArabyBot\Tests;

use ArabyBot\ArabyBot;
use ArabyBot\ArabyBotException;
use ArabyBot\Laravel\Notifications\ArabyBotChannel;
use ArabyBot\Laravel\Notifications\ArabyBotMessage;
use PHPUnit\Framework\TestCase;

/**
 * The channel works on any notifiable/notification objects, so it is tested here without Laravel.
 */
final class NotificationChannelTest extends TestCase
{
    /** @var FakeHttp */
    private $http;

    protected function setUp(): void
    {
        $this->http = new FakeHttp();
    }

    private function channel(?string $from = null): ArabyBotChannel
    {
        return new ArabyBotChannel(new ArabyBot(['send_key' => 'abk_test', 'http' => $this->http]), $from);
    }

    /**
     * @return array<string, mixed>
     */
    private function sent(): array
    {
        return (array) json_decode((string) $this->http->last()['body'], true);
    }

    public function testATemplateNotificationGoesToTheRoutedNumber(): void
    {
        $this->http->reply(202, ['success' => true, 'id' => 5, 'status' => 'accepted']);

        $notifiable = new class {
            public function routeNotificationFor(string $driver, $notification = null): ?string
            {
                return $driver === 'arabybot' ? '966501234567' : null;
            }
        };
        $notification = new class {
            public function toArabyBot($notifiable): ArabyBotMessage
            {
                return ArabyBotMessage::template('order_shipped')->language('ar')->variables(['Sara', 1042])->reference('o-1042');
            }
        };

        $res = $this->channel('201000000000')->send($notifiable, $notification);

        self::assertSame(5, $res['id']);
        self::assertStringEndsWith('/api/v1/messages/template', $this->http->last()['url']);
        self::assertSame([
            'to'        => '966501234567',
            'template'  => 'order_shipped',
            'language'  => 'ar',
            'variables' => ['Sara', 1042],
            'reference' => 'o-1042',
            'from'      => '201000000000',
        ], $this->sent());
    }

    public function testAStringIsSentAsAText(): void
    {
        $this->http->reply(202, ['success' => true, 'id' => 6]);

        $notifiable   = new class {
            /** @var string */
            public $phone = '201001234567';
        };
        $notification = new class {
            public function toArabyBot($notifiable): string
            {
                return 'Your order is on its way.';
            }
        };

        $this->channel()->send($notifiable, $notification);

        self::assertStringEndsWith('/api/v1/messages/text', $this->http->last()['url']);
        self::assertSame(['to' => '201001234567', 'text' => 'Your order is on its way.'], $this->sent());
    }

    public function testTheMessageCanNameItsOwnNumberAndSender(): void
    {
        $this->http->reply(202, ['success' => true]);

        $notifiable   = new class {
            public function routeNotificationForWhatsapp($notification = null): string
            {
                return '966500000000';
            }
        };
        $notification = new class {
            public function toArabyBot($notifiable): ArabyBotMessage
            {
                return ArabyBotMessage::text('Hi')->to('966511111111')->from('966522222222')->variables(['ignored']);
            }
        };

        $this->channel('201000000000')->send($notifiable, $notification);

        self::assertSame(['to' => '966511111111', 'text' => 'Hi', 'from' => '966522222222'], $this->sent());
    }

    public function testNobodyToSendToSendsNothing(): void
    {
        $notification = new class {
            public function toArabyBot($notifiable): ArabyBotMessage
            {
                return ArabyBotMessage::template('welcome');
            }
        };

        self::assertNull($this->channel()->send(new \stdClass(), $notification));
        self::assertSame([], $this->http->requests);
    }

    public function testANotificationWithoutToArabyBotIsAClearError(): void
    {
        $this->expectException(ArabyBotException::class);
        $this->expectExceptionMessage('has no toArabyBot');

        $this->channel()->send(new \stdClass(), new \stdClass());
    }
}
