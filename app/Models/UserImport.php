<?php

namespace App\Models;

use App\Enums\UserImportFailureEnum;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'library_id',
    'school_year_id',
    'user_id',
    'original_filename',
    'file_path',
    'file_size',
    'sheet_name',
    'status',
    'headers',
    'column_map',
    'total_rows',
    'pending_rows',
    'processing_rows',
    'preparation_failed_rows',
    'import_failed_rows',
    'processed_rows',
    'imported_rows',
    'failed_rows',
    'completed_attempts',
    'processing_token',
    'lease_expires_at',
    'failure_code',
    'failure_message',
    'started_at',
    'finished_at',
])]
class UserImport extends ImportRecord
{
    protected function casts(): array
    {
        return parent::casts() + [
            'failure_code' => UserImportFailureEnum::class,
            'school_year_id' => 'integer',
            'file_size' => 'integer',
            'headers' => 'array',
            'column_map' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Library, $this>
     */
    public function library(): BelongsTo
    {
        return $this->belongsTo(Library::class);
    }

    /**
     * @return BelongsTo<SchoolYear, $this>
     */
    public function schoolYear(): BelongsTo
    {
        return $this->belongsTo(SchoolYear::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * @return HasMany<UserImportRow, $this>
     */
    public function rows(): HasMany
    {
        return $this->hasMany(UserImportRow::class);
    }

    public function hasImportedOutput(): bool
    {
        return $this->imported_rows > 0 || $this->rows()->whereNotNull('user_id')->exists();
    }
}
