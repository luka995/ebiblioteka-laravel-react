<?php

namespace App\Exceptions;

use App\Enums\UserImportFailureEnum;
use RuntimeException;
use Throwable;

class UserImportFileException extends RuntimeException
{
    public function __construct(public readonly UserImportFailureEnum $failureCode, ?Throwable $previous = null)
    {
        parent::__construct($failureCode->getLabel(), previous: $previous);
    }
}
