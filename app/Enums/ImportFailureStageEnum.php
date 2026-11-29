<?php

namespace App\Enums;

use App\Enums\Traits\EnumToArray;
use Override;

enum ImportFailureStageEnum: string
{
    use EnumToArray;

    case Preparation = 'preparation';
    case Processing = 'processing';

    #[Override]
    public function getLabel(): string
    {
        return match ($this) {
            self::Preparation => __('imports.failure_stages.preparation'),
            self::Processing => __('imports.failure_stages.processing'),
        };
    }
}
