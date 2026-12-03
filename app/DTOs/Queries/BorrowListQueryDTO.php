<?php

namespace App\DTOs\Queries;

final readonly class BorrowListQueryDTO
{
    /**
     * @param  array<int, int>  $tagIds
     */
    public function __construct(
        public SortingDTO $sorting,
        public ?string $status = null,
        public ?string $search = null,
        public ?string $dateFrom = null,
        public ?string $dateTo = null,
        public bool $overdue = false,
        public ?int $classId = null,
        public array $tagIds = [],
        public int $perPage = 25,
    ) {}
}
