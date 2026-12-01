<?php

namespace App\Jobs;

use App\Enums\BookImportFailureEnum;
use App\Enums\ImportFailureStageEnum;
use App\Enums\ImportRowStatusEnum;
use App\Enums\ImportStatusEnum;
use App\Enums\UserImportFailureEnum;
use App\Models\ImportRecord;
use App\Services\Imports\ImportCounterService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Traits\Localizable;
use Throwable;

abstract class ProcessImportJob implements ShouldQueue
{
    use Localizable;

    /**
     * @return class-string<ImportRecord>
     */
    abstract protected function importModelClass(): string;

    abstract protected function importId(): int;

    /**
     * @return 'book'|'user'
     */
    abstract protected function importType(): string;

    abstract protected function locale(): string;

    abstract protected function failureCode(): BookImportFailureEnum|UserImportFailureEnum;

    protected function queueFailureException(?Throwable $exception): ?string
    {
        return $exception === null ? null : $exception::class;
    }

    public function failed(?Throwable $exception): void
    {
        $type = $this->importType();
        $importId = $this->importId();

        Log::channel(config("{$type}_imports.log_channel"))->error("{$type}_import.queue_failed", [
            "{$type}_import_id" => $importId,
            'exception' => $this->queueFailureException($exception),
        ]);

        $this->withLocale($this->locale(), fn () => DB::transaction(function () use ($importId, $type): void {
            $modelClass = $this->importModelClass();
            $import = $modelClass::query()->lockForUpdate()->find($importId);

            if ($import === null || $import->status !== ImportStatusEnum::Processing) {
                return;
            }

            if ($import->lease_expires_at?->isFuture()) {
                Log::channel(config("{$type}_imports.log_channel"))->warning(
                    "{$type}_import.processing_failure_deferred",
                    ["{$type}_import_id" => $import->id],
                );

                return;
            }

            $this->markFailed($import, app(ImportCounterService::class));
            $import->update(['processing_token' => null, 'lease_expires_at' => null]);
        }));
    }

    protected function markFailed(ImportRecord $import, ImportCounterService $counters): void
    {
        $failureCode = $this->failureCode();

        $import->rows()->whereNotNull('processing_requested_at')
            ->whereIn('status', [ImportRowStatusEnum::Pending, ImportRowStatusEnum::Processing])
            ->update([
                'status' => ImportRowStatusEnum::Failed,
                'failure_stage' => ImportFailureStageEnum::Processing,
                'failure_code' => $failureCode,
                'failure_message' => $failureCode->getLabel(),
                'completed_attempts' => DB::raw("completed_attempts + CASE WHEN status = 'processing' THEN 1 ELSE 0 END"),
                'processing_requested_at' => null,
                'processed_at' => now(),
            ]);
        $counters->update($import);
        $import->update([
            'status' => ImportStatusEnum::Failed,
            'failure_code' => $failureCode,
            'failure_message' => $failureCode->getLabel(),
            'finished_at' => now(),
        ]);

        $type = $this->importType();
        Log::channel(config("{$type}_imports.log_channel"))->error(
            "{$type}_import.processing_failed",
            ["{$type}_import_id" => $import->id],
        );
    }
}
