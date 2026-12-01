<?php

namespace App\DTOs\Queries;

use App\Enums\ImportRowStatusEnum;
use App\Enums\UserImportFailureEnum;

final readonly class UserImportRowListQueryDTO
{
    public function __construct(
        public SortingDTO $sorting,
        public ?ImportRowStatusEnum $status = null,
        public ?UserImportFailureEnum $failureCode = null,
        public ?string $search = null,
        public int $perPage = 200,
    ) {}
}
