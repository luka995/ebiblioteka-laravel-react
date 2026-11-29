<?php

namespace App\Enums;

use App\Enums\Traits\EnumToArray;
use Override;

enum ImportStatusEnum: string
{
    use EnumToArray;

    case Pending = 'pending';
    case Ready = 'ready';
    case Processing = 'processing';
    case Completed = 'completed';
    case CompletedWithErrors = 'completed_with_errors';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    #[Override]
    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => __('imports.status.pending'),
            self::Ready => __('imports.status.ready'),
            self::Processing => __('imports.status.processing'),
            self::Completed => __('imports.status.completed'),
            self::CompletedWithErrors => __('imports.status.completed_with_errors'),
            self::Failed => __('imports.status.failed'),
            self::Cancelled => __('imports.status.cancelled'),
        };
    }
}
