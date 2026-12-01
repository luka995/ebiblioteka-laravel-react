<?php

namespace App\Enums;

use App\Enums\Traits\EnumToArray;
use Override;

enum ImportPreparationStateEnum: string
{
    use EnumToArray;

    case Queued = 'queued';
    case Preparing = 'preparing';
    case QueuedStalled = 'queued_stalled';
    case RunningStalled = 'running_stalled';
    case Ready = 'ready';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    #[Override]
    public function getLabel(): string
    {
        return match ($this) {
            self::Queued => __('imports.preparation_states.queued'),
            self::Preparing => __('imports.preparation_states.preparing'),
            self::QueuedStalled => __('imports.preparation_states.queued_stalled'),
            self::RunningStalled => __('imports.preparation_states.running_stalled'),
            self::Ready => __('imports.preparation_states.ready'),
            self::Failed => __('imports.preparation_states.failed'),
            self::Cancelled => __('imports.preparation_states.cancelled'),
        };
    }
}
