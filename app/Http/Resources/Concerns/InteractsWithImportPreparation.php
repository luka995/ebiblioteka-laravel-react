<?php

namespace App\Http\Resources\Concerns;

use App\Models\ImportRecord;
use App\Models\User;
use App\Services\Imports\ImportPreparationStateService;

trait InteractsWithImportPreparation
{
    /**
     * @return array<string, mixed>
     */
    public function preparationFields(ImportRecord $importRecord, ?User $user): array
    {
        $preparation = app(ImportPreparationStateService::class);
        $state = $preparation->state($importRecord);

        return [
            'preparation_state' => $state->value,
            'preparation_state_label' => $state->getLabel(),
            'preparation_message' => $preparation->message($importRecord, $state),
            'preparation_elapsed_seconds' => $preparation->elapsedSeconds($importRecord),
            'can_retry_preparation' => $user?->can('retryPreparation', $importRecord) === true
                && ! $importRecord->hasImportedOutput(),
        ];
    }
}
