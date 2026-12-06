<?php

declare(strict_types=1);

namespace ArabyBot\Http;

/**
 * Thrown by an HTTP client when no answer arrived (network error or timeout).
 */
final class TransportException extends \RuntimeException
{
    /** @var bool */
    private $timedOut;

    public function __construct(string $message, bool $timedOut = false, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
        $this->timedOut = $timedOut;
    }

    public function timedOut(): bool
    {
        return $this->timedOut;
    }
}
