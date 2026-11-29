<?php

namespace App\Models;

use App\Enums\ImportStatusEnum;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $library_id
 * @property string $file_path
 * @property ImportStatusEnum $status
 * @property int $total_rows
 * @property int $pending_rows
 * @property int $processing_rows
 * @property int $preparation_failed_rows
 * @property int $import_failed_rows
 * @property int $processed_rows
 * @property int $imported_rows
 * @property int $failed_rows
 * @property int $completed_attempts
 * @property string|null $processing_token
 * @property CarbonInterface|null $lease_expires_at
 * @property CarbonInterface|null $started_at
 * @property CarbonInterface|null $finished_at
 * @property CarbonInterface|null $updated_at
 */
abstract class ImportRecord extends Model
{
    protected function casts(): array
    {
        return [
            'status' => ImportStatusEnum::class,
            'total_rows' => 'integer',
            'pending_rows' => 'integer',
            'processing_rows' => 'integer',
            'preparation_failed_rows' => 'integer',
            'import_failed_rows' => 'integer',
            'processed_rows' => 'integer',
            'imported_rows' => 'integer',
            'failed_rows' => 'integer',
            'completed_attempts' => 'integer',
            'lease_expires_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<Model, $this>
     */
    abstract public function rows(): HasMany;

    abstract public function hasImportedOutput(): bool;
}
