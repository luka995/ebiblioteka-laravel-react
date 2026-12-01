<?php

namespace App\Services\UserImports;

use App\DTOs\Queries\UserImportRowListQueryDTO;
use App\Enums\ImportRowStatusEnum;
use App\Enums\ImportStatusEnum;
use App\Jobs\ProcessUserImportJob;
use App\Models\UserImport;
use App\Services\Queries\UserImportRowQueryService;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class UserImportStartService
{
    public function __construct(private readonly UserImportRowQueryService $rows) {}

    /**
     * @param  list<int>  $rowIds
     */
    public function start(UserImport $import, array $rowIds): int
    {
        Validator::make(['row_ids' => $rowIds], [
            'row_ids' => ['required', 'array', 'list', 'min:1', 'max:'.config('user_imports.max_rows')],
            'row_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ])->validate();

        return $this->startSelected($import, function (UserImport $lockedImport) use ($rowIds): array {
            $selected = $lockedImport->rows()->whereIn('id', $rowIds)
                ->where('status', ImportRowStatusEnum::Pending)
                ->lockForUpdate()
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            if (count($selected) !== count($rowIds)) {
                throw ValidationException::withMessages(['row_ids' => __('user_imports.errors.invalid_selection')]);
            }

            return $selected;
        });
    }

    public function startMatching(UserImport $import, UserImportRowListQueryDTO $filters): int
    {
        return $this->startSelected(
            $import,
            fn (UserImport $lockedImport): array => $this->rows->matchingIds(
                $filters,
                $lockedImport,
                ImportRowStatusEnum::Pending->value,
            ),
        );
    }

    /**
     * @param  Closure(UserImport): list<int>  $select
     */
    private function startSelected(UserImport $import, Closure $select): int
    {
        return DB::transaction(function () use ($import, $select): int {
            $import = UserImport::lockForUpdate()->findOrFail($import->id);

            if ($import->status !== ImportStatusEnum::Ready) {
                $exception = ValidationException::withMessages(['import' => __('user_imports.errors.not_ready')]);
                $exception->status = 409;

                throw $exception;
            }

            $rowIds = $select($import);

            if ($rowIds === []) {
                throw ValidationException::withMessages(['row_ids' => __('user_imports.errors.invalid_selection')]);
            }

            $import->rows()->whereIn('id', $rowIds)->update([
                'processing_requested_at' => now(),
            ]);
            $import->update([
                'status' => ImportStatusEnum::Processing,
                'finished_at' => null,
                'failure_code' => null,
                'failure_message' => null,
                'processing_token' => null,
                'lease_expires_at' => null,
            ]);
            ProcessUserImportJob::dispatch($import->id)->afterCommit();

            return count($rowIds);
        });
    }
}
