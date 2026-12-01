<?php

namespace App\Services\Imports;

use App\Enums\ImportStatusEnum;
use App\Models\ImportRecord;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;

class ImportPreparationRetryService
{
    public function __construct(private readonly ImportCounterService $counters) {}

    /**
     * @template TImport of ImportRecord
     *
     * @param  TImport  $import
     * @param  class-string<ShouldQueue>  $jobClass
     * @return TImport
     */
    public function retry(ImportRecord $import, string $jobClass): ImportRecord
    {
        return DB::transaction(function () use ($import, $jobClass): ImportRecord {
            /** @var ImportRecord $import */
            $import = $import->newQuery()->lockForUpdate()->where('id', $import->getKey())->firstOrFail();

            if (! in_array($import->status, [ImportStatusEnum::Pending, ImportStatusEnum::Failed], true)) {
                abort(409, __('imports.errors.preparation_not_retryable'));
            }

            if ($import->hasImportedOutput()) {
                abort(409, __('imports.errors.cannot_retry_imported'));
            }

            $import->rows()->delete();
            $this->counters->reset($import);
            $import->update([
                'status' => ImportStatusEnum::Pending,
                'processing_token' => null,
                'lease_expires_at' => null,
                'failure_code' => null,
                'failure_message' => null,
                'started_at' => null,
                'finished_at' => null,
            ]);
            $jobClass::dispatch($import->getKey())->afterCommit();

            return $import->refresh();
        });
    }
}
