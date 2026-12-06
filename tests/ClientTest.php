<?php

declare(strict_types=1);

namespace ArabyBot\Tests;

use ArabyBot\ArabyBot;
use ArabyBot\ArabyBotException;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    /** @var FakeHttp */
    private $http;

    /** @var list<int> */
    private $slept = [];

    protected function setUp(): void
    {
        $this->http  = new FakeHttp();
        $this->slept = [];
        foreach (['ARABYBOT_SEND_KEY', 'ARABYBOT_STORE_KEY', 'ARABYBOT_OTP_PUBLIC_KEY', 'ARABYBOT_OTP_SECRET'] as $name) {
            putenv($name);
        }
    }

    /**
     * @param array<string, mixed> $options
     */
    private function client(array $options = []): ArabyBot
    {
        return new ArabyBot($options + [
            'send_key'       => 'abk_test',
            'store_key'      => 'abst_test',
            'otp_public_key' => 'ab_otp_test',
            'otp_secret'     => 'sk_otp_test',
            'http'           => $this->http,
            'sleep'          => function (int $ms): void {
                $this->slept[] = $ms;
            },
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function sentJson(): array
    {
        return (array) json_decode((string) $this->http->last()['body'], true);
    }

    public function testSendTemplateCarriesTheKeyAndTheBody(): void
    {
        $this->http->reply(202, ['success' => true, 'id' => 9183, 'status' => 'accepted']);

        $res = $this->client()->whatsapp->sendTemplate([
            'to'        => '966501234567',
            'template'  => 'order_shipped',
            'language'  => 'ar',
            'variables' => ['سارة', '1042'],
            'reference' => 'order-1042-shipped',
        ]);

        self::assertSame(9183, $res['id']);
        $req = $this->http->last();
        self::assertSame('POST', $req['method']);
        self::assertSame('https://app.arabybot.com/api/v1/messages/template', $req['url']);
        self::assertSame('Bearer abk_test', $req['headers']['Authorization']);
        self::assertSame('application/json', $req['headers']['Content-Type']);
        self::assertStringStartsWith('arabybot-php/' . ArabyBot::VERSION, $req['headers']['User-Agent']);
        self::assertSame(['سارة', '1042'], $this->sentJson()['variables']);
        self::assertStringContainsString('سارة', (string) $req['body'], 'Arabic is sent as is, not escaped');
    }

    public function testTheFacadeMethodsReturnTheSameResources(): void
    {
        $client = $this->client();
        self::assertSame($client->whatsapp, $client->whatsapp());
        self::assertSame($client->otp, $client->otp());
        self::assertSame($client->store, $client->store());
    }

    public function testKeysFallBackToEnvironmentVariables(): void
    {
        putenv('ARABYBOT_SEND_KEY=abk_from_env');
        $this->http->reply(200, ['success' => true, 'name' => 'Main']);

        (new ArabyBot(['http' => $this->http]))->whatsapp->me();

        self::assertSame('Bearer abk_from_env', $this->http->last()['headers']['Authorization']);
        putenv('ARABYBOT_SEND_KEY');
    }

    public function testAMissingKeyThrowsBeforeAnythingIsSent(): void
    {
        $client = new ArabyBot(['http' => $this->http]);

        try {
            $client->store->orders();
            self::fail('expected NO_KEY');
        } catch (ArabyBotException $e) {
            self::assertSame('NO_KEY', $e->getErrorCode());
        }
        self::assertSame([], $this->http->requests);
    }

    public function testRequiredParametersAreChecked(): void
    {
        $this->expectException(ArabyBotException::class);
        $this->expectExceptionMessage('template is required.');

        $this->client()->whatsapp->sendTemplate(['to' => '966501234567']);
    }

    public function testAnErrorAnswerBecomesAnException(): void
    {
        $this->http->reply(409, ['success' => false, 'error_code' => 'TEMPLATE_NOT_APPROVED', 'message' => 'The template is not approved yet.']);

        try {
            $this->client()->whatsapp->sendTemplate(['to' => '966501234567', 'template' => 'welcome']);
            self::fail('expected an exception');
        } catch (ArabyBotException $e) {
            self::assertSame(409, $e->getStatus());
            self::assertSame('TEMPLATE_NOT_APPROVED', $e->getErrorCode());
            self::assertSame('The template is not approved yet.', $e->getMessage());
            self::assertSame('TEMPLATE_NOT_APPROVED', $e->getBody()['error_code'] ?? null);
        }
        self::assertCount(1, $this->http->requests, 'a refused send is never repeated');
    }

    public function testSuccessFalseOnA200IsStillAnError(): void
    {
        $this->http->reply(200, ['success' => false, 'error' => 'invalid_code', 'message' => 'Wrong code.', 'attempts_remaining' => 2]);

        try {
            $this->client()->otp->verify('req_1', '000000');
            self::fail('expected invalid_code');
        } catch (ArabyBotException $e) {
            self::assertSame('invalid_code', $e->getErrorCode());
            self::assertSame(2, $e->getAttemptsRemaining());
        }
    }

    public function testAnAnswerThatIsNotJsonIsABadResponse(): void
    {
        $this->http->reply(500, '<html>oops</html>');

        try {
            $this->client()->whatsapp->sendText(['to' => '201001234567', 'text' => 'Hi']);
            self::fail('expected BAD_RESPONSE');
        } catch (ArabyBotException $e) {
            self::assertSame('BAD_RESPONSE', $e->getErrorCode());
            self::assertSame(500, $e->getStatus());
        }
    }

    public function testA429WithAShortWaitIsTriedAgain(): void
    {
        $this->http
            ->reply(429, ['success' => false, 'error_code' => 'RATE_LIMITED', 'retry_after' => 2])
            ->reply(202, ['success' => true, 'id' => 1, 'status' => 'accepted']);

        $res = $this->client()->whatsapp->sendTemplate(['to' => '966501234567', 'template' => 'welcome']);

        self::assertSame(1, $res['id']);
        self::assertSame([2000], $this->slept);
        self::assertCount(2, $this->http->requests);
    }

    public function testA429WithALongWaitIsReturnedAtOnce(): void
    {
        $this->http->reply(429, ['success' => false, 'error_code' => 'MONTHLY_LIMIT'], ['Retry-After' => '3600']);

        try {
            $this->client()->whatsapp->sendTemplate(['to' => '966501234567', 'template' => 'welcome']);
            self::fail('expected MONTHLY_LIMIT');
        } catch (ArabyBotException $e) {
            self::assertSame('MONTHLY_LIMIT', $e->getErrorCode());
            self::assertSame(3600, $e->getRetryAfter());
        }
        self::assertSame([], $this->slept);
    }

    public function testACodeLimitIsNeverRetried(): void
    {
        $this->http->reply(429, ['success' => false, 'error' => 'cooldown', 'retry_after' => 30]);

        try {
            $this->client()->otp->send(['phone' => '966501234567']);
            self::fail('expected cooldown');
        } catch (ArabyBotException $e) {
            self::assertSame('cooldown', $e->getErrorCode());
            self::assertSame(30, $e->getRetryAfter());
        }
        self::assertCount(1, $this->http->requests);
    }

    public function testReadsAreTriedAgainAfterA503(): void
    {
        $this->http->reply(503, ['success' => false])->reply(200, ['success' => true, 'name' => 'Shop']);

        self::assertSame('Shop', $this->client()->store->info()['name']);
        self::assertCount(2, $this->http->requests);
    }

    public function testASendWithoutAReferenceIsNotRepeatedAfterA503(): void
    {
        $this->http->reply(503, ['success' => false, 'error_code' => 'UNAVAILABLE']);

        $this->expectException(ArabyBotException::class);
        try {
            $this->client()->whatsapp->sendText(['to' => '201001234567', 'text' => 'Hi']);
        } finally {
            self::assertCount(1, $this->http->requests);
        }
    }

    public function testASendWithAReferenceIsRepeatedAfterALostAnswer(): void
    {
        $this->http->fail()->reply(202, ['success' => true, 'id' => 7, 'duplicate' => true]);

        $res = $this->client()->whatsapp->sendText(['to' => '201001234567', 'text' => 'Hi', 'reference' => 'ref-1']);

        self::assertTrue($res['duplicate']);
        self::assertCount(2, $this->http->requests);
    }

    public function testNoAnswerBecomesNetworkOrTimeout(): void
    {
        $this->http->fail(true);
        try {
            $this->client(['max_retries' => 0])->store->info();
            self::fail('expected TIMEOUT');
        } catch (ArabyBotException $e) {
            self::assertSame('TIMEOUT', $e->getErrorCode());
            self::assertSame(0, $e->getStatus());
        }

        $this->http->fail(false);
        try {
            $this->client(['max_retries' => 0])->store->info();
            self::fail('expected NETWORK');
        } catch (ArabyBotException $e) {
            self::assertSame('NETWORK', $e->getErrorCode());
        }
    }

    public function testOtpRequestsAreSignedOverTheExactBody(): void
    {
        $this->http->reply(200, ['success' => true, 'request_id' => 'req_9', 'expires_in' => 300]);

        $res = $this->client()->otp->send(['phone' => '966501234567', 'lang' => 'ar']);

        self::assertSame('req_9', $res['request_id']);
        $req = $this->http->last();
        self::assertSame('https://app.arabybot.com/wa_otp_api/send', $req['url']);
        self::assertSame('ab_otp_test', $req['headers']['X-Public-Key']);
        self::assertSame('sha256=' . hash_hmac('sha256', (string) $req['body'], 'sk_otp_test'), $req['headers']['X-Signature']);
    }

    public function testOtpWithoutASecretIsNotSigned(): void
    {
        $this->http->reply(200, ['success' => true, 'status' => 'pending']);

        $this->client(['otp_secret' => ''])->otp->status('req 1/2');

        $req = $this->http->last();
        self::assertArrayNotHasKey('X-Signature', $req['headers']);
        self::assertSame('https://app.arabybot.com/wa_otp_api/status/req%201%2F2', $req['url'], 'a path value is encoded');
    }

    public function testStoreQueriesDropEmptyFilters(): void
    {
        $this->http->reply(200, ['success' => true, 'orders' => [], 'has_more' => false]);

        $this->client()->store->orders(['status' => 'new', 'since' => null, 'page' => 2]);

        self::assertSame('https://app.arabybot.com/store_api/v1/orders?status=new&page=2', $this->http->last()['url']);
        self::assertSame('Bearer abst_test', $this->http->last()['headers']['Authorization']);
    }

    public function testEachOrderWalksEveryPage(): void
    {
        $this->http
            ->reply(200, ['success' => true, 'orders' => [['number' => '1'], ['number' => '2']], 'has_more' => true])
            ->reply(200, ['success' => true, 'orders' => [['number' => '3']], 'has_more' => false]);

        $numbers = [];
        foreach ($this->client()->store->eachOrder(['status' => 'confirmed']) as $order) {
            $numbers[] = $order['number'];
        }

        self::assertSame(['1', '2', '3'], $numbers);
        self::assertStringEndsWith('?status=confirmed&page=2', $this->http->last()['url']);
    }

    public function testANullIsSentAsNullToClearAValue(): void
    {
        $this->http->reply(200, ['success' => true]);

        $this->client()->store->updatePrice(311, ['price' => 249, 'compare_at_price' => null]);

        self::assertSame('https://app.arabybot.com/store_api/v1/products/311/price', $this->http->last()['url']);
        self::assertSame('{"price":249,"compare_at_price":null}', $this->http->last()['body']);
    }

    public function testUpdateStockNeedsStockOrDelta(): void
    {
        $this->expectException(ArabyBotException::class);
        $this->expectExceptionMessage('stock or delta is required.');

        $this->client()->store->updateStock(311, ['variant_id' => 87]);
    }

    public function testOptionsReachTheRequest(): void
    {
        $this->http->reply(200, ['success' => true]);

        $this->client(['base_url' => 'https://example.test/', 'timeout' => 1500, 'app_info' => 'my-shop/2.1'])->whatsapp->me();

        $req = $this->http->last();
        self::assertSame('https://example.test/api/v1/me', $req['url']);
        self::assertSame(1500, $req['timeout']);
        self::assertStringEndsWith(' my-shop/2.1', $req['headers']['User-Agent']);
    }
}
