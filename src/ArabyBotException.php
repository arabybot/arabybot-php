<?php

declare(strict_types=1);

namespace ArabyBot;

/**
 * Every failure the SDK reports: an answer from ArabyBot that is not a success, a request that could not be made, or a
 * key that was not given.
 */
class ArabyBotException extends \RuntimeException
{
    /** @var int HTTP status (0 when no answer arrived). */
    private $status;

    /** @var string ArabyBot's error code, e.g. INVALID_KEY, TEMPLATE_NOT_APPROVED, invalid_code, read_only_key. */
    private $errorCode;

    /** @var int|null Seconds to wait before trying again, when ArabyBot said so. */
    private $retryAfter;

    /** @var int|null Verification codes only: tries left after a wrong code. */
    private $attemptsRemaining;

    /** @var array<string, mixed>|null The parsed answer, as ArabyBot sent it. */
    private $body;

    /**
     * @param array<string, mixed>|null $body
     */
    public function __construct(
        string $message,
        string $errorCode = 'ERROR',
        int $status = 0,
        ?int $retryAfter = null,
        ?int $attemptsRemaining = null,
        ?array $body = null,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message !== '' ? $message : $errorCode, $status, $previous);
        $this->status            = $status;
        $this->errorCode         = $errorCode;
        $this->retryAfter        = $retryAfter;
        $this->attemptsRemaining = $attemptsRemaining;
        $this->body              = $body;
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }

    public function getAttemptsRemaining(): ?int
    {
        return $this->attemptsRemaining;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getBody(): ?array
    {
        return $this->body;
    }
}
