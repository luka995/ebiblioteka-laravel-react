<?php

namespace App\Services\UserImports;

use App\DTOs\Queries\UserImportRowListQueryDTO;
use App\Enums\ImportRowStatusEnum;
use App\Enums\ImportStatusEnum;
use App\Jobs\ProcessUserImportJob;
use App\Models\UserImport;
use App\Services\Imports\ImportCounterService;
use App\Services\Queries\UserImportRowQueryService;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class UserImportRetryService
{
    public function __construct(
        private readonly ImportCounterService $counters,
        private readonly UserImportRowQueryService $rows,
    ) {}

    /**
     * @param  list<int>  $rowIds
     */
    public function retry(UserImport $import, array $rowIds): int
    {
        Validator::make(['row_ids' => $rowIds], [
            'row_ids' => ['required', 'array', 'list', 'min:1', 'max:'.config('user_imports.max_rows')],
            'row_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ])->validate();

        return $this->retrySelected($import, function (UserImport $lockedImport) use ($rowIds): array {
            $selected = $lockedImport->rows()->whereIn('id', $rowIds)
                ->where('status', ImportRowStatusEnum::Failed)
                ->lockForUpdate()
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->all();

            if (count($selected) !== count($rowIds)) {
                throw ValidationException::withMessages(['row_ids' => __('user_imports.errors.invalid_retry_selection')]);
            }

            return $selected;
        });
    }

    public function retryMatching(UserImport $import, UserImportRowListQueryDTO $filters): int
    {
        return $this->retrySelected(
            $import,
            fn (UserImport $lockedImport): array => $this->rows->matchingIds(
                $filters,
                $lockedImport,
                ImportRowStatusEnum::Failed->value,
            ),
        );
    }

    /**
     * @param  Closure(UserImport): list<int>  $select
     */
    private function retrySelected(UserImport $import, Closure $select): int
    {
        return DB::transaction(function () use ($import, $select): int {
            $import = UserImport::lockForUpdate()->findOrFail($import->id);

            if (! in_array($import->status, [
                ImportStatusEnum::Ready,
                ImportStatusEnum::Completed,
                ImportStatusEnum::CompletedWithErrors,
                ImportStatusEnum::Failed,
            ], true)) {
                abort(409, __('user_imports.errors.import_busy'));
            }

            $rowIds = $select($import);

            if ($rowIds === []) {
                throw ValidationException::withMessages(['row_ids' => __('user_imports.errors.invalid_retry_selection')]);
            }

            $import->rows()->whereIn('id', $rowIds)->update([
                'status' => ImportRowStatusEnum::Pending,
                'failure_stage' => null,
                'failure_code' => null,
                'failure_message' => null,
                'resolved_payload' => null,
                'field_sources' => null,
                'processing_requested_at' => now(),
                'processed_at' => null,
                'user_id' => null,
                'class_id' => null,
                'bar_code' => null,
            ]);
            $import->update([
                'status' => ImportStatusEnum::Processing,
                'finished_at' => null,
                'failure_code' => null,
                'failure_message' => null,
                'processing_token' => null,
                'lease_expires_at' => null,
            ]);
            $this->counters->update($import);
            ProcessUserImportJob::dispatch($import->id)->afterCommit();

            return count($rowIds);
        });
    }
}
