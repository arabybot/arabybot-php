<?php

declare(strict_types=1);

namespace ArabyBot\Resources;

use ArabyBot\ArabyBotException;
use ArabyBot\Http\Transport;
use ArabyBot\Support\Params;

/**
 * Verification codes over WhatsApp — public key `ab_otp_…` and secret `sk_otp_…` of an OTP app.
 *
 * When the secret is given, every request is signed (`X-Signature: sha256=…`), which matches the app's «Sign
 * requests» setting. A code limit (cooldown, rate_limit_phone) is never retried silently: you get the exception with
 * getRetryAfter() and decide what to tell the person.
 */
final class Otp
{
    /** @var Transport */
    private $transport;

    /** @var string|null */
    private $publicKey;

    /** @var string|null */
    private $secret;

    public function __construct(Transport $transport, ?string $publicKey, ?string $secret)
    {
        $this->transport = $transport;
        $this->publicKey = $publicKey;
        $this->secret    = $secret;
    }

    /**
     * Send a code. Answers request_id, expires_in and expires_at.
     *
     * @param array{phone: string, lang?: string, length?: int, expiry_seconds?: int, metadata?: array<string, mixed>} $params
     *
     * @return array<string, mixed>
     */
    public function send(array $params): array
    {
        Params::required($params, 'phone');

        return $this->call('POST', '/send', $params);
    }

    /**
     * Check the code the person typed. A wrong code throws ArabyBotException with the error code `invalid_code` and
     * getAttemptsRemaining().
     *
     * @return array<string, mixed>
     */
    public function verify(string $requestId, string $code): array
    {
        return $this->call('POST', '/verify', [
            'request_id' => Params::value($requestId, 'request_id'),
            'code'       => Params::value($code, 'code'),
        ]);
    }

    /**
     * Send the same request's code again.
     *
     * @return array<string, mixed>
     */
    public function resend(string $requestId): array
    {
        return $this->call('POST', '/resend', ['request_id' => Params::value($requestId, 'request_id')]);
    }

    /**
     * pending, verified, expired, consumed or failed.
     *
     * @return array<string, mixed>
     */
    public function status(string $requestId): array
    {
        return $this->call('GET', '/status/' . Params::segment($requestId, 'request_id'));
    }

    /**
     * The app behind the key and its settings.
     *
     * @return array<string, mixed>
     */
    public function ping(): array
    {
        return $this->call('GET', '/ping');
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, ?array $body = null): array
    {
        $publicKey = $this->publicKey;
        $secret    = $this->secret;

        return $this->transport->request($method, '/wa_otp_api' . $path, null, $body, static function (string $raw) use ($publicKey, $secret): array {
            if ($publicKey === null || $publicKey === '') {
                throw new ArabyBotException('No OTP public key: pass otp_public_key (ab_otp_…) or set ARABYBOT_OTP_PUBLIC_KEY.', 'NO_KEY');
            }
            $headers = ['X-Public-Key' => $publicKey];
            if ($secret !== null && $secret !== '') {
                $headers['X-Signature'] = 'sha256=' . hash_hmac('sha256', $raw, $secret);
            }

            return $headers;
        }, false, $method === 'GET');
    }
}
