<?php

declare(strict_types=1);

namespace ArabyBot;

/**
 * Checks the signed webhooks ArabyBot sends, against the RAW request body.
 */
final class Webhook
{
    /**
     * Check a store webhook (order.created, order.updated, ping) and return the parsed event.
     *
     * The signature is HMAC-SHA256 over `timestamp . "." . body` with the webhook's secret, in the headers
     * X-ArabyBot-Signature and X-ArabyBot-Timestamp.
     *
     * @param string $rawBody   the body exactly as received (in Laravel: $request->getContent())
     * @param array<string, string|string[]> $headers request headers (any case); or pass $signature and $timestamp
     * @param int    $tolerance seconds a timestamp may be off (0 = no check)
     *
     * @return array<string, mixed>
     *
     * @throws ArabyBotException BAD_SIGNATURE or STALE_TIMESTAMP
     */
    public static function verifyStore(
        string $rawBody,
        string $secret,
        array $headers = [],
        ?string $signature = null,
        ?string $timestamp = null,
        int $tolerance = 300,
        ?int $now = null
    ): array {
        if ($secret === '') {
            throw new ArabyBotException('secret is required.', 'MISSING_PARAMETER');
        }
        $sig = $signature ?? self::header($headers, 'x-arabybot-signature');
        $ts  = $timestamp ?? self::header($headers, 'x-arabybot-timestamp');
        if ($sig === null || $sig === '' || $ts === null || ! ctype_digit($ts)) {
            throw new ArabyBotException('X-ArabyBot-Signature or X-ArabyBot-Timestamp is missing.', 'BAD_SIGNATURE');
        }
        if ($tolerance > 0 && abs(($now ?? time()) - (int) $ts) > $tolerance) {
            throw new ArabyBotException('The webhook timestamp is outside the allowed window.', 'STALE_TIMESTAMP');
        }
        if (! self::equal($sig, hash_hmac('sha256', $ts . '.' . $rawBody, $secret))) {
            throw new ArabyBotException('The webhook signature does not match.', 'BAD_SIGNATURE');
        }

        return self::decode($rawBody);
    }

    /**
     * Check a verification-code webhook (otp.verified) and return the parsed event.
     * The signature is HMAC-SHA256 over the body with the OTP app's secret.
     *
     * @param array<string, string|string[]> $headers
     *
     * @return array<string, mixed>
     *
     * @throws ArabyBotException BAD_SIGNATURE
     */
    public static function verifyOtp(string $rawBody, string $secret, array $headers = [], ?string $signature = null): array
    {
        if ($secret === '') {
            throw new ArabyBotException('secret is required.', 'MISSING_PARAMETER');
        }
        $sig = $signature ?? self::header($headers, 'x-arabybot-signature');
        if ($sig === null || $sig === '') {
            throw new ArabyBotException('X-ArabyBot-Signature is missing.', 'BAD_SIGNATURE');
        }
        if (! self::equal($sig, hash_hmac('sha256', $rawBody, $secret))) {
            throw new ArabyBotException('The webhook signature does not match.', 'BAD_SIGNATURE');
        }

        return self::decode($rawBody);
    }

    private static function equal(string $given, string $expected): bool
    {
        $given = (string) preg_replace('/^sha256=/i', '', trim($given));

        return hash_equals($expected, strtolower($given));
    }

    /**
     * @param array<string, string|string[]> $headers
     */
    private static function header(array $headers, string $name): ?string
    {
        foreach ($headers as $k => $v) {
            if (strtolower((string) $k) === $name) {
                $v = is_array($v) ? reset($v) : $v;

                return $v === false || $v === null ? null : trim((string) $v);
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function decode(string $rawBody): array
    {
        $data = json_decode($rawBody, true);
        if (! is_array($data)) {
            throw new ArabyBotException('The webhook body is not JSON.', 'BAD_BODY');
        }

        return $data;
    }
}
