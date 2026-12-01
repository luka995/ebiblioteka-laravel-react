<?php

namespace App\Services\Imports;

use App\Enums\ImportPreparationStateEnum;
use App\Enums\ImportStatusEnum;
use App\Models\ImportRecord;

class ImportPreparationStateService
{
    public function state(ImportRecord $import): ImportPreparationStateEnum
    {
        if ($import->status === ImportStatusEnum::Failed) {
            return ImportPreparationStateEnum::Failed;
        }

        if ($import->status === ImportStatusEnum::Cancelled) {
            return ImportPreparationStateEnum::Cancelled;
        }

        if ($import->status !== ImportStatusEnum::Pending) {
            return ImportPreparationStateEnum::Ready;
        }

        if ($import->started_at === null) {
            $queuedAt = $import->updated_at ?? $import->created_at ?? now();

            return $queuedAt->lte(now()->subSeconds((int) config('imports.preparation.queued_stall_seconds', 30)))
                ? ImportPreparationStateEnum::QueuedStalled
                : ImportPreparationStateEnum::Queued;
        }

        $leaseExpired = $import->lease_expires_at === null || $import->lease_expires_at->isPast();
        $heartbeatStale = $import->updated_at?->lte(
            now()->subSeconds((int) config('imports.preparation.running_stall_seconds', 120))
        ) ?? false;

        return $leaseExpired || $heartbeatStale
            ? ImportPreparationStateEnum::RunningStalled
            : ImportPreparationStateEnum::Preparing;
    }

    public function message(ImportRecord $import, ImportPreparationStateEnum $state): ?string
    {
        return match ($state) {
            ImportPreparationStateEnum::Queued => __('imports.preparation.queued'),
            ImportPreparationStateEnum::Preparing => __('imports.preparation.preparing'),
            ImportPreparationStateEnum::QueuedStalled => __('imports.preparation.queued_stalled'),
            ImportPreparationStateEnum::RunningStalled => __('imports.preparation.running_stalled'),
            ImportPreparationStateEnum::Failed => $import->failure_message
                ?: __('imports.preparation.failed'),
            ImportPreparationStateEnum::Cancelled => __('imports.preparation.cancelled'),
            ImportPreparationStateEnum::Ready => null,
        };
    }

    public function elapsedSeconds(ImportRecord $import): int
    {
        $startedAt = $import->started_at ?? $import->updated_at ?? $import->created_at;

        return $startedAt === null ? 0 : max(0, (int) $startedAt->diffInSeconds(now()));
    }
}
