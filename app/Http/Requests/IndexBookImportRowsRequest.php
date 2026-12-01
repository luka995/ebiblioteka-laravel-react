<?php

namespace App\Http\Requests;

use App\DTOs\Queries\BookImportRowListQueryDTO;
use App\DTOs\Queries\SortingDTO;
use App\Enums\BookImportFailureEnum;
use App\Enums\BookImportModeEnum;
use App\Enums\ImportRowStatusEnum;
use Illuminate\Validation\Rule;

class IndexBookImportRowsRequest extends IndexRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['nullable', Rule::enum(ImportRowStatusEnum::class)],
            'failure_code' => ['nullable', Rule::enum(BookImportFailureEnum::class)],
            'attempt_mode' => ['nullable', Rule::enum(BookImportModeEnum::class)],
            'search' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function toQueryDTO(): BookImportRowListQueryDTO
    {
        $data = $this->validated();

        return new BookImportRowListQueryDTO(
            new SortingDTO($data['sort'] ?? null, $data['direction'] ?? null),
            isset($data['status']) ? ImportRowStatusEnum::from($data['status']) : null,
            isset($data['failure_code']) ? BookImportFailureEnum::from($data['failure_code']) : null,
            isset($data['attempt_mode']) ? BookImportModeEnum::from($data['attempt_mode']) : null,
            $data['search'] ?? null,
            (int) ($data['per_page'] ?? 200),
        );
    }
}
