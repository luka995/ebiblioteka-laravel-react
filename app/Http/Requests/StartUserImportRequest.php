<?php

namespace App\Http\Requests;

use App\Enums\ImportRowStatusEnum;

class StartUserImportRequest extends UserImportSelectionRequest
{
    protected function selectableStatus(): string
    {
        return ImportRowStatusEnum::Pending->value;
    }
}
