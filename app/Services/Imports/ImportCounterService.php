<?php

namespace App\Services\Imports;

use App\Enums\ImportFailureStageEnum;
use App\Enums\ImportRowStatusEnum;
use App\Enums\ImportStatusEnum;
use App\Models\ImportRecord;
use Illuminate\Support\Facades\DB;

class ImportCounterService
{
    public function reset(ImportRecord $import): void
    {
        $import->update([
            'total_rows' => 0,
            'pending_rows' => 0,
            'processing_rows' => 0,
            'preparation_failed_rows' => 0,
            'import_failed_rows' => 0,
            'processed_rows' => 0,
            'imported_rows' => 0,
            'failed_rows' => 0,
            'completed_attempts' => 0,
        ]);
    }

    public function rowStarted(ImportRecord $import): void
    {
        DB::table($import->getTable())->where('id', $import->getKey())->update([
            'pending_rows' => DB::raw('GREATEST(pending_rows - 1, 0)'),
            'processing_rows' => DB::raw('processing_rows + 1'),
        ]);
    }

    public function rowImported(ImportRecord $import): void
    {
        DB::table($import->getTable())->where('id', $import->getKey())->update([
            'processing_rows' => DB::raw('GREATEST(processing_rows - 1, 0)'),
            'imported_rows' => DB::raw('imported_rows + 1'),
            'processed_rows' => DB::raw('processed_rows + 1'),
        ]);
    }

    public function rowFailed(ImportRecord $import): void
    {
        DB::table($import->getTable())->where('id', $import->getKey())->update([
            'processing_rows' => DB::raw('GREATEST(processing_rows - 1, 0)'),
            'import_failed_rows' => DB::raw('import_failed_rows + 1'),
            'failed_rows' => DB::raw('failed_rows + 1'),
            'processed_rows' => DB::raw('processed_rows + 1'),
        ]);
    }

    public function update(ImportRecord $import): void
    {
        /** @var object{total: int|string, pending: int|string, processing: int|string, imported: int|string, preparation_failed: int|string, import_failed: int|string, attempts: int|string} $counts */
        $counts = $import->rows()->selectRaw(
            'COUNT(*) AS total,
            COUNT(*) FILTER (WHERE status = ?) AS pending,
            COUNT(*) FILTER (WHERE status = ?) AS processing,
            COUNT(*) FILTER (WHERE status = ?) AS imported,
            COUNT(*) FILTER (WHERE status = ? AND failure_stage = ?) AS preparation_failed,
            COUNT(*) FILTER (WHERE status = ? AND failure_stage = ?) AS import_failed,
            COALESCE(SUM(completed_attempts), 0) AS attempts',
            [
                ImportRowStatusEnum::Pending->value,
                ImportRowStatusEnum::Processing->value,
                ImportRowStatusEnum::Imported->value,
                ImportRowStatusEnum::Failed->value,
                ImportFailureStageEnum::Preparation->value,
                ImportRowStatusEnum::Failed->value,
                ImportFailureStageEnum::Processing->value,
            ],
        )->first();

        $imported = (int) $counts->imported;
        $preparationFailed = (int) $counts->preparation_failed;
        $importFailed = (int) $counts->import_failed;

        $import->update([
            'total_rows' => (int) $counts->total,
            'pending_rows' => (int) $counts->pending,
            'processing_rows' => (int) $counts->processing,
            'preparation_failed_rows' => $preparationFailed,
            'import_failed_rows' => $importFailed,
            'imported_rows' => $imported,
            'failed_rows' => $preparationFailed + $importFailed,
            'processed_rows' => $imported + $importFailed,
            'completed_attempts' => (int) $counts->attempts,
        ]);
    }

    public function finishBatch(ImportRecord $import): void
    {
        $this->update($import);

        if ($import->rows()->whereNotNull('processing_requested_at')
            ->whereIn('status', [ImportRowStatusEnum::Pending, ImportRowStatusEnum::Processing])->exists()) {
            return;
        }

        $status = $import->rows()->where('status', ImportRowStatusEnum::Pending)->exists()
            ? ImportStatusEnum::Ready
            : ($import->failed_rows > 0 ? ImportStatusEnum::CompletedWithErrors : ImportStatusEnum::Completed);

        $import->update([
            'status' => $status,
            'finished_at' => $status === ImportStatusEnum::Ready ? null : now(),
        ]);
    }
}
