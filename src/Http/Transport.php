<?php

declare(strict_types=1);

namespace ArabyBot\Http;

use ArabyBot\ArabyBot;
use ArabyBot\ArabyBotException;

/**
 * One HTTP door. Each of the three APIs (WhatsApp send, verification codes, store) has its own key and its own answer
 * shape; this turns them all into a parsed array or an ArabyBotException.
 *
 * @internal
 */
final class Transport
{
    /** @var string */
    private $baseUrl;

    /** @var int milliseconds */
    private $timeout;

    /** @var int */
    private $maxRetries;

    /** @var int seconds */
    private $maxRetryWait;

    /** @var callable(string, string, array<string, string>, ?string, int): array{status: int, headers: array<string, string>, body: string} */
    private $http;

    /** @var callable(int): void milliseconds */
    private $sleep;

    /** @var string */
    private $userAgent;

    /**
     * @param array<string, mixed> $options
     */
    public function __construct(array $options)
    {
        $this->baseUrl      = rtrim((string) ($options['base_url'] ?? ArabyBot::DEFAULT_BASE_URL), '/');
        $this->timeout      = isset($options['timeout']) ? max(1, (int) $options['timeout']) : 30000;
        $this->maxRetries   = isset($options['max_retries']) ? max(0, (int) $options['max_retries']) : 2;
        $this->maxRetryWait = isset($options['max_retry_wait']) ? max(0, (int) $options['max_retry_wait']) : 60;
        $this->http         = $options['http'] ?? new CurlClient();
        $this->sleep        = $options['sleep'] ?? static function (int $ms): void {
            usleep($ms * 1000);
        };
        $this->userAgent = 'arabybot-php/' . ArabyBot::VERSION . ' PHP/' . PHP_VERSION
            . (isset($options['app_info']) && $options['app_info'] !== '' ? ' ' . $options['app_info'] : '');

        if (! is_callable($this->http)) {
            throw new ArabyBotException('The http option must be callable.', 'BAD_OPTION');
        }
    }

    /**
     * @param array<string, mixed>|null $query
     * @param array<string, mixed>|null $body
     * @param callable(string): array<string, string> $auth headers that carry the key, given the exact body sent
     * @param bool $retry429   a 429 here means «not processed, try later»
     * @param bool|null $idempotent safe to send again after a lost answer or a 5xx (default: GET only)
     *
     * @return array<string, mixed>
     */
    public function request(
        string $method,
        string $path,
        ?array $query,
        ?array $body,
        callable $auth,
        bool $retry429 = true,
        ?bool $idempotent = null
    ): array {
        $idempotent = $idempotent ?? $method === 'GET';
        $url        = $this->baseUrl . $path;

        $q = [];
        foreach ($query ?? [] as $k => $v) {
            if ($v !== null && $v !== '') {
                $q[$k] = is_bool($v) ? ($v ? 'true' : 'false') : (string) $v;
            }
        }
        if ($q !== []) {
            $url .= '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986);
        }

        // The body goes as given: a null is sent as null (e.g. compare_at_price => null clears it).
        $raw = null;
        if ($body !== null) {
            $raw = json_encode($body === [] ? new \stdClass() : $body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($raw === false) {
                throw new ArabyBotException('The request body could not be encoded as JSON: ' . json_last_error_msg(), 'BAD_PARAMETER');
            }
        }

        $headers = [
            'Accept'     => 'application/json',
            'User-Agent' => $this->userAgent,
        ];
        if ($raw !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        // A missing key throws here, before anything is sent.
        $headers = array_merge($headers, $auth($raw ?? ''));

        for ($attempt = 0; ; $attempt++) {
            try {
                $res = ($this->http)($method, $url, $headers, $raw, $this->timeout);
            } catch (TransportException $e) {
                if ($idempotent && $attempt < $this->maxRetries) {
                    ($this->sleep)(500 * (2 ** $attempt));

                    continue;
                }

                throw new ArabyBotException(
                    $e->timedOut() ? sprintf('No answer from ArabyBot within %d ms.', $this->timeout) : 'Could not reach ArabyBot: ' . $e->getMessage(),
                    $e->timedOut() ? 'TIMEOUT' : 'NETWORK',
                    0,
                    null,
                    null,
                    null,
                    $e
                );
            }

            $status = (int) $res['status'];
            $text   = (string) $res['body'];
            $data   = $text === '' ? [] : json_decode($text, true);
            if (! is_array($data)) {
                $data = null;
            }

            $failed = $status < 200 || $status >= 300 || $data === null
                || (array_key_exists('success', $data) && $data['success'] === false)
                || (array_key_exists('ok', $data) && $data['ok'] === false);
            if (! $failed) {
                return $data;
            }

            $wait  = self::retryAfter($res['headers'] ?? [], $data);
            $again = $attempt < $this->maxRetries
                && (($status === 429 && $retry429 && ($wait === null || $wait <= $this->maxRetryWait))
                    || ($idempotent && in_array($status, [502, 503, 504], true)));
            if ($again) {
                ($this->sleep)($status === 429 && $wait !== null ? $wait * 1000 : 500 * (2 ** $attempt));

                continue;
            }

            if ($data === null) {
                throw new ArabyBotException(sprintf('ArabyBot answered HTTP %d without JSON.', $status), 'BAD_RESPONSE', $status, $wait);
            }

            $code    = $data['error_code'] ?? ($data['error'] ?? ('HTTP_' . $status));
            $message = $data['message_en'] ?? ($data['message'] ?? sprintf('ArabyBot answered HTTP %d.', $status));

            throw new ArabyBotException(
                is_string($message) ? $message : sprintf('ArabyBot answered HTTP %d.', $status),
                is_scalar($code) ? (string) $code : 'HTTP_' . $status,
                $status,
                $wait,
                isset($data['attempts_remaining']) && is_numeric($data['attempts_remaining']) ? (int) $data['attempts_remaining'] : null,
                $data
            );
        }
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, mixed>|null $data
     */
    private static function retryAfter(array $headers, ?array $data): ?int
    {
        if ($data !== null && isset($data['retry_after']) && is_numeric($data['retry_after'])) {
            return (int) $data['retry_after'];
        }
        foreach ($headers as $name => $value) {
            if (strtolower((string) $name) === 'retry-after' && is_numeric($value)) {
                return (int) $value;
            }
        }

        return null;
    }
}
