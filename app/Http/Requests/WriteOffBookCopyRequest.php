<?php

namespace App\Http\Requests;

use App\Models\BookCopy;
use App\Services\ActiveLibraryService;
use Illuminate\Foundation\Http\FormRequest;

class WriteOffBookCopyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function prepareForValidation(): void
    {
        if ($this->user()->isSuperAdmin()) {
            return;
        }

        /** @var BookCopy $copy */
        $copy = $this->route('bookCopy');
        $active = app(ActiveLibraryService::class)->resolve($this->user());

        abort_unless($active && $copy->library_id === $active->id, 404);
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'out_of_date' => ['sometimes', 'boolean'],
            'unusable' => ['sometimes', 'boolean'],
            'occurred_at' => ['nullable', 'date'],
            'notice' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if (! $this->boolean('out_of_date') && ! $this->boolean('unusable')) {
                $validator->errors()->add(
                    'out_of_date',
                    __('validation.custom.book_copy_write_off_reason_required'),
                );
            }
        });
    }
}
