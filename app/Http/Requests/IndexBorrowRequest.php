<?php

namespace App\Http\Requests;

use App\DTOs\Queries\BorrowListQueryDTO;
use App\DTOs\Queries\SortingDTO;
use Illuminate\Validation\Rule;

class IndexBorrowRequest extends IndexRequest
{
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'status' => ['nullable', Rule::in(['active', 'history', 'overdue', 'all'])],
            'search' => ['nullable', 'string', 'max:255'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'overdue' => ['sometimes', 'boolean'],
            'class_id' => ['nullable', 'integer', Rule::exists('classes', 'id')],
            'tag_ids' => ['nullable', 'array'],
            'tag_ids.*' => ['integer', Rule::exists('tags', 'id')],
        ]);
    }

    public function toQueryDTO(): BorrowListQueryDTO
    {
        $validated = $this->validated();

        return new BorrowListQueryDTO(
            new SortingDTO($validated['sort'] ?? null, $validated['direction'] ?? null),
            $validated['status'] ?? null,
            $validated['search'] ?? null,
            $validated['date_from'] ?? null,
            $validated['date_to'] ?? null,
            (bool) ($validated['overdue'] ?? false),
            isset($validated['class_id']) ? (int) $validated['class_id'] : null,
            array_values(array_unique(array_map('intval', $validated['tag_ids'] ?? []))),
            (int) ($validated['per_page'] ?? 25),
        );
    }
}
