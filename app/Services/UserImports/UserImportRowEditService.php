<?php

namespace App\Services\UserImports;

use App\DTOs\ExcelImportHeaderMapDTO;
use App\Enums\ImportRowStatusEnum;
use App\Enums\ImportStatusEnum;
use App\Enums\UserImportFailureEnum;
use App\Models\UserImport;
use App\Models\UserImportRow;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell;

class UserImportRowEditService
{
    public function __construct(
        private readonly UserImportHeaderMapper $headers,
        private readonly UserImportRowPayloadMapper $payloads,
    ) {}

    /**
     * @param  array<string, mixed>  $changes
     */
    public function update(UserImport $import, int $rowId, int $inputVersion, array $changes): UserImportRow
    {
        return DB::transaction(function () use ($import, $rowId, $inputVersion, $changes): UserImportRow {
            $import = UserImport::lockForUpdate()->findOrFail($import->id);

            if (in_array($import->status, [ImportStatusEnum::Pending, ImportStatusEnum::Processing], true)) {
                abort(409, __('user_imports.errors.import_busy'));
            }

            $row = $import->rows()->whereKey($rowId)->lockForUpdate()->firstOrFail();

            if (! in_array($row->status, [ImportRowStatusEnum::Pending, ImportRowStatusEnum::Failed], true)) {
                abort(409, __('user_imports.errors.row_not_editable'));
            }

            if ($row->input_version !== $inputVersion) {
                abort(409, __('user_imports.errors.stale_input'));
            }

            $normalized = $this->normalizeChanges($changes, $row->row_number);
            $this->validateIdentityChange($import, $row, $changes, $normalized);
            $overrides = array_replace($row->input_overrides ?? [], $normalized);
            $effective = array_replace($row->raw_payload, $overrides);

            $row->update([
                'input_overrides' => $overrides,
                'input_version' => $row->input_version + 1,
                'first_name' => $this->searchValue($effective['first_name'] ?? null),
                'last_name' => $this->searchValue($effective['last_name'] ?? null),
                'username' => $this->searchValue($effective['username'] ?? null),
                'email' => $this->searchValue($effective['email'] ?? null),
                'jmbg' => $this->searchValue($effective['jmbg'] ?? null),
                'class_name' => $this->searchValue($effective['class'] ?? null),
                'tags' => is_array($effective['tags'] ?? null) ? array_values($effective['tags']) : [],
            ]);

            return $row->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function normalizeChanges(array $changes, int $rowNumber): array
    {
        $allowed = $this->headers->fields();
        $unknown = array_diff(array_keys($changes), $allowed);

        if ($unknown !== []) {
            throw ValidationException::withMessages([
                'changes' => __('user_imports.errors.invalid_changes'),
            ]);
        }

        $normalized = [];

        foreach ($changes as $field => $value) {
            $missing = $this->missingFailure($field);

            if ($value === null || (is_string($value) && trim($value) === '')) {
                if ($missing !== null) {
                    $this->invalidField($field, $missing);
                }

                $normalized[$field] = $field === 'tags' ? [] : null;

                continue;
            }

            if ($field === 'tags' && is_array($value)
                && array_is_list($value) && count(array_filter($value, is_string(...))) === count($value)) {
                $value = implode(', ', $value);

                if (trim($value) === '') {
                    $normalized[$field] = [];

                    continue;
                }
            }

            if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
                $this->invalidField($field);
            }

            $result = $this->payloads->map(
                [Cell::fromValue($value)],
                $rowNumber,
                new ExcelImportHeaderMapDTO('preview', $rowNumber, [$field], [$field => 0]),
                false,
            );

            if ($result === null || $result->failureCode !== null) {
                $this->invalidField($field, $result?->failureCode);
            }

            $normalizedValue = $result->payload[$field] ?? ($field === 'tags' ? [] : null);

            if ($missing !== null && ! filled($normalizedValue)) {
                $this->invalidField($field, $missing);
            }

            $normalized[$field] = $normalizedValue;
        }

        return $normalized;
    }

    private function searchValue(mixed $value): ?string
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * @param  array<string, mixed>  $changes
     * @param  array<string, mixed>  $normalized
     */
    private function validateIdentityChange(UserImport $import, UserImportRow $row, array $changes, array $normalized): void
    {
        $fields = array_values(array_intersect(['username', 'email', 'jmbg'], array_keys($changes)));

        if ($fields === []) {
            return;
        }

        $effective = array_replace($row->raw_payload, $row->input_overrides ?? [], $normalized);
        $others = $import->rows()->where('id', '<>', $row->id)->get(['raw_payload', 'input_overrides']);

        foreach ($others as $other) {
            $otherPayload = array_replace($other->raw_payload, $other->input_overrides ?? []);

            foreach ($fields as $field) {
                if (! filled($effective[$field] ?? null) || ! filled($otherPayload[$field] ?? null)) {
                    continue;
                }

                $current = $field === 'jmbg'
                    ? (string) $effective[$field]
                    : mb_strtolower(trim((string) $effective[$field]), 'UTF-8');
                $candidate = $field === 'jmbg'
                    ? (string) $otherPayload[$field]
                    : mb_strtolower(trim((string) $otherPayload[$field]), 'UTF-8');

                if ($current !== $candidate) {
                    continue;
                }

                $failure = match ($field) {
                    'username' => UserImportFailureEnum::DuplicateUsername,
                    'email' => UserImportFailureEnum::DuplicateEmail,
                    'jmbg' => UserImportFailureEnum::DuplicateJmbg,
                };

                throw ValidationException::withMessages([
                    'changes.'.$field => $failure->getLabel(),
                ]);
            }
        }
    }

    private function invalidField(string $field, ?UserImportFailureEnum $failure = null): never
    {
        throw ValidationException::withMessages([
            'changes.'.$field => ($failure ?? UserImportFailureEnum::InvalidFieldValue)->getLabel(),
        ]);
    }

    private function missingFailure(string $field): ?UserImportFailureEnum
    {
        return match ($field) {
            'first_name' => UserImportFailureEnum::MissingFirstName,
            'last_name' => UserImportFailureEnum::MissingLastName,
            'username' => UserImportFailureEnum::MissingUsername,
            default => null,
        };
    }
}
