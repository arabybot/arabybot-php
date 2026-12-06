<?php

declare(strict_types=1);

namespace ArabyBot\Tests;

use ArabyBot\Http\TransportException;

/**
 * A stand-in HTTP client: answers from a queue and keeps every request it was given.
 */
final class FakeHttp
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string, timeout: int}> */
    public $requests = [];

    /** @var list<array{status: int, headers: array<string, string>, body: string}|\Throwable> */
    private $queue = [];

    /**
     * @param array<string, mixed>|string|null $body
     * @param array<string, string> $headers
     */
    public function reply(int $status, $body = null, array $headers = []): self
    {
        $this->queue[] = [
            'status'  => $status,
            'headers' => $headers,
            'body'    => is_array($body) ? (string) json_encode($body) : (string) $body,
        ];

        return $this;
    }

    public function fail(bool $timedOut = false): self
    {
        $this->queue[] = new TransportException($timedOut ? 'Operation timed out' : 'Could not resolve host', $timedOut);

        return $this;
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    public function __invoke(string $method, string $url, array $headers, ?string $body, int $timeoutMs): array
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body, 'timeout' => $timeoutMs];
        $next = array_shift($this->queue);
        if ($next === null) {
            throw new \LogicException('FakeHttp: no answer queued for ' . $method . ' ' . $url);
        }
        if ($next instanceof \Throwable) {
            throw $next;
        }

        return $next;
    }

    /**
     * @return array{method: string, url: string, headers: array<string, string>, body: ?string, timeout: int}
     */
    public function last(): array
    {
        $last = end($this->requests);
        if ($last === false) {
            throw new \LogicException('FakeHttp: nothing was sent.');
        }

        return $last;
    }
}
