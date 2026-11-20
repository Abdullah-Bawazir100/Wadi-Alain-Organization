<?php

namespace App\Shared\Exceptions;

use Exception;

abstract class DomainException extends Exception
{
    public function __construct(
        string $message,
        int $code = 400
    ) {
        parent::__construct($message, $code);
    }
}
