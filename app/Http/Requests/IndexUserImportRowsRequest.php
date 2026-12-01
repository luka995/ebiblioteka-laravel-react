<?php

namespace App\Http\Requests;

use App\DTOs\Queries\SortingDTO;
use App\DTOs\Queries\UserImportRowListQueryDTO;
use App\Enums\ImportRowStatusEnum;
use App\Enums\UserImportFailureEnum;
use Illuminate\Validation\Rule;

class IndexUserImportRowsRequest extends IndexRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['nullable', Rule::enum(ImportRowStatusEnum::class)],
            'failure_code' => ['nullable', Rule::enum(UserImportFailureEnum::class)],
            'search' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function toQueryDTO(): UserImportRowListQueryDTO
    {
        $data = $this->validated();

        return new UserImportRowListQueryDTO(
            new SortingDTO($data['sort'] ?? null, $data['direction'] ?? null),
            isset($data['status']) ? ImportRowStatusEnum::from($data['status']) : null,
            isset($data['failure_code']) ? UserImportFailureEnum::from($data['failure_code']) : null,
            $data['search'] ?? null,
            (int) ($data['per_page'] ?? 200),
        );
    }
}
