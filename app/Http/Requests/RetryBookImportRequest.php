<?php

namespace App\Http\Requests;

use App\Enums\ImportRowStatusEnum;

class RetryBookImportRequest extends BookImportSelectionRequest
{
    protected function selectableStatus(): string
    {
        return ImportRowStatusEnum::Failed->value;
    }
}
