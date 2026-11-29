<?php

namespace App\Http\Requests;

use App\Enums\ImportRowStatusEnum;

class StartBookImportRequest extends BookImportSelectionRequest
{
    protected function selectableStatus(): string
    {
        return ImportRowStatusEnum::Pending->value;
    }
}
