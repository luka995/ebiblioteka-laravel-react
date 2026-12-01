<?php

namespace App\Http\Requests;

use App\Enums\ImportRowStatusEnum;

class RetryUserImportRequest extends UserImportSelectionRequest
{
    protected function selectableStatus(): string
    {
        return ImportRowStatusEnum::Failed->value;
    }
}
