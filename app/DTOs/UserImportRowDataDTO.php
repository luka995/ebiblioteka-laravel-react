<?php

namespace App\DTOs;

use App\Enums\UserImportFailureEnum;

final readonly class UserImportRowDataDTO
{
    /**
     * @param  array<string, string|list<string>|null>  $payload
     */
    public function __construct(
        public int $rowNumber,
        public array $payload,
        public ?UserImportFailureEnum $failureCode = null,
        public ?string $failureField = null,
    ) {}
}
