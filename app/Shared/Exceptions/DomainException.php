<?php

namespace App\Shared\Exceptions;

use Exception;
use Throwable;

abstract class DomainException extends Exception
{
    public function __construct(
        string $message,
        int $code = 400,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public function errors(): mixed
    {
        return null;
    }

    /**
     * @return array<string, string|int>
     */
    public function headers(): array
    {
        return [];
    }
}
