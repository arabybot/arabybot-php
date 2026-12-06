<?php

declare(strict_types=1);

namespace ArabyBot\Http;

/**
 * The default HTTP client: cURL, TLS verified, no redirects followed.
 *
 * Any callable with the same signature can replace it (`new ArabyBot(['http' => $callable])`), for tests or for a
 * PSR-18 client of your own.
 */
final class CurlClient
{
    /**
     * @param array<string, string> $headers
     *
     * @return array{status: int, headers: array<string, string>, body: string}
     *
     * @throws TransportException when no answer arrived
     */
    public function __invoke(string $method, string $url, array $headers, ?string $body, int $timeoutMs): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new TransportException('Could not start a request.', false);
        }

        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }

        $received = [];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $lines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_TIMEOUT_MS     => max(1, $timeoutMs),
            CURLOPT_CONNECTTIMEOUT_MS => min(max(1, $timeoutMs), 10000),
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$received): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $received[strtolower(trim($parts[0]))] = trim($parts[1]);
                }

                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $text = curl_exec($ch);
        if ($text === false) {
            $errno   = curl_errno($ch);
            $message = curl_error($ch);
            self::close($ch);

            throw new TransportException($message !== '' ? $message : 'No answer.', $errno === CURLE_OPERATION_TIMEDOUT);
        }

        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        self::close($ch);

        return ['status' => $status, 'headers' => $received, 'body' => (string) $text];
    }

    /**
     * curl_close() frees the handle on PHP 7 only; from PHP 8.0 it does nothing and PHP 8.5 marks it deprecated.
     *
     * @param resource|\CurlHandle $ch
     */
    private static function close($ch): void
    {
        if (PHP_VERSION_ID < 80000) {
            curl_close($ch);
        }
    }
}
