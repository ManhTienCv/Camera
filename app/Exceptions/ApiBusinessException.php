<?php

namespace App\Exceptions;

use RuntimeException;

class ApiBusinessException extends RuntimeException
{
    protected int $statusCode;

    /** @var array<string, mixed> */
    protected array $payload;

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function __construct(string $message, int $statusCode = 400, ?array $payload = null)
    {
        parent::__construct($message);
        $this->statusCode = $statusCode;
        $this->payload = $payload ?? ['message' => $message];
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->payload;
    }
}
