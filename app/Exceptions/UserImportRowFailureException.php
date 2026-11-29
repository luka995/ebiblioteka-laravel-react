<?php

namespace App\Exceptions;

use App\Enums\UserImportFailureEnum;
use RuntimeException;

class UserImportRowFailureException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $diagnostics
     */
    public function __construct(
        public readonly UserImportFailureEnum $failure,
        public readonly ?string $field = null,
        public readonly array $diagnostics = [],
    ) {
        parent::__construct($failure->getLabel());
    }
}
