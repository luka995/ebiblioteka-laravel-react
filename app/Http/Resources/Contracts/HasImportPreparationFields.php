<?php

namespace App\Http\Resources\Contracts;

use App\Models\ImportRecord;
use App\Models\User;

interface HasImportPreparationFields
{
    /**
     * @return array<string, mixed>
     */
    public function preparationFields(ImportRecord $importRecord, ?User $user): array;
}
