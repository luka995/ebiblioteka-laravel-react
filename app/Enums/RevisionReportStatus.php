<?php

namespace App\Enums;

use App\Enums\Traits\EnumToArray;

/**
 * Status generisanja PDF revizijskog izveštaja.
 */
enum RevisionReportStatus: string
{
    use EnumToArray;

    case Pending = 'pending';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => __('revision.status.pending'),
            self::Processing => __('revision.status.processing'),
            self::Completed => __('revision.status.completed'),
            self::Failed => __('revision.status.failed'),
        };
    }

    public function isInProgress(): bool
    {
        return in_array($this, [self::Pending, self::Processing], true);
    }

    public function isFinished(): bool
    {
        return in_array($this, [self::Completed, self::Failed], true);
    }
}
