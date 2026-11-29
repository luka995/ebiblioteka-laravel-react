<?php

namespace App\Models;

use App\Enums\BookImportFailureEnum;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'library_id',
    'user_id',
    'original_filename',
    'file_path',
    'file_size',
    'sheet_name',
    'status',
    'has_inventory_column',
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
class BookImport extends ImportRecord
{
    protected function casts(): array
    {
        return parent::casts() + [
            'failure_code' => BookImportFailureEnum::class,
            'file_size' => 'integer',
            'has_inventory_column' => 'boolean',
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<BookImportRow, $this>
     */
    public function rows(): HasMany
    {
        return $this->hasMany(BookImportRow::class);
    }

    public function hasImportedOutput(): bool
    {
        return $this->imported_rows > 0 || $this->rows()
            ->where(fn ($query) => $query->whereNotNull('book_id')->orWhereNotNull('book_copy_id'))
            ->exists();
    }
}
