<?php

declare(strict_types=1);

namespace ArabyBot\Tests;

use ArabyBot\ArabyBotException;
use ArabyBot\Webhook;
use PHPUnit\Framework\TestCase;

final class WebhookTest extends TestCase
{
    private const SECRET = 'whsec_test';

    private function body(): string
    {
        return '{"event":"order.created","order":{"number":"1042","total":249,"currency":"SAR","customer":{"name":"سارة"}}}';
    }

    public function testAStoreWebhookWithTheRightSignatureIsAccepted(): void
    {
        $ts  = (string) time();
        $sig = hash_hmac('sha256', $ts . '.' . $this->body(), self::SECRET);

        $event = Webhook::verifyStore($this->body(), self::SECRET, [
            'X-ArabyBot-Signature' => $sig,
            'x-arabybot-timestamp' => [$ts],
        ]);

        self::assertSame('order.created', $event['event']);
        self::assertSame('سارة', $event['order']['customer']['name']);
    }

    public function testASha256PrefixAndUpperCaseHexAreAccepted(): void
    {
        $ts  = '1767225600';
        $sig = 'sha256=' . strtoupper(hash_hmac('sha256', $ts . '.' . $this->body(), self::SECRET));

        $event = Webhook::verifyStore($this->body(), self::SECRET, [], $sig, $ts, 300, 1767225700);

        self::assertSame('1042', $event['order']['number']);
    }

    public function testAChangedBodyIsRefused(): void
    {
        $ts  = (string) time();
        $sig = hash_hmac('sha256', $ts . '.' . $this->body(), self::SECRET);

        $this->expectException(ArabyBotException::class);
        $this->expectExceptionMessage('does not match');

        Webhook::verifyStore(str_replace('249', '1', $this->body()), self::SECRET, [], $sig, $ts);
    }

    public function testAnOldTimestampIsRefused(): void
    {
        $ts  = '1767225600';
        $sig = hash_hmac('sha256', $ts . '.' . $this->body(), self::SECRET);

        try {
            Webhook::verifyStore($this->body(), self::SECRET, [], $sig, $ts, 300, 1767225600 + 301);
            self::fail('expected STALE_TIMESTAMP');
        } catch (ArabyBotException $e) {
            self::assertSame('STALE_TIMESTAMP', $e->getErrorCode());
        }

        // tolerance 0 turns the check off
        self::assertSame('order.created', Webhook::verifyStore($this->body(), self::SECRET, [], $sig, $ts, 0, 1767225600 + 99999)['event']);
    }

    public function testMissingHeadersAreRefused(): void
    {
        try {
            Webhook::verifyStore($this->body(), self::SECRET, []);
            self::fail('expected BAD_SIGNATURE');
        } catch (ArabyBotException $e) {
            self::assertSame('BAD_SIGNATURE', $e->getErrorCode());
        }
    }

    public function testAnEmptySecretIsAMistakeNotAPass(): void
    {
        $this->expectException(ArabyBotException::class);
        $this->expectExceptionMessage('secret is required.');

        Webhook::verifyStore($this->body(), '', [], 'x', (string) time());
    }

    public function testAnOtpWebhookIsSignedOverTheBodyOnly(): void
    {
        $body = '{"event":"otp.verified","request_id":"req_9","phone":"966501234567"}';
        $sig  = 'sha256=' . hash_hmac('sha256', $body, 'sk_otp_test');

        self::assertSame('req_9', Webhook::verifyOtp($body, 'sk_otp_test', ['X-ArabyBot-Signature' => $sig])['request_id']);

        $this->expectException(ArabyBotException::class);
        Webhook::verifyOtp($body, 'another_secret', ['X-ArabyBot-Signature' => $sig]);
    }

    public function testABodyThatIsNotJsonIsRefusedAfterTheSignature(): void
    {
        $body = 'not json';
        $sig  = hash_hmac('sha256', $body, 'sk_otp_test');

        try {
            Webhook::verifyOtp($body, 'sk_otp_test', [], $sig);
            self::fail('expected BAD_BODY');
        } catch (ArabyBotException $e) {
            self::assertSame('BAD_BODY', $e->getErrorCode());
        }
    }
}
