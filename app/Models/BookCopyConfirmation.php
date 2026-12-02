<?php

namespace App\Models;

use Database\Factories\BookCopyConfirmationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Potvrda ispravnosti fizicke jedinice u reviziji.
 *
 * Legacy ekvivalent: `book_copies_confirmed`. Kopija moze imati vise
 * potvrda; brisanje je soft delete da bi ostala u istoriji.
 */
#[Fillable([
    'library_id',
    'book_copy_id',
    'confirmed_on',
    'created_by_id',
    'deleted_by_id',
])]
class BookCopyConfirmation extends Model
{
    /** @use HasFactory<BookCopyConfirmationFactory> */
    use HasFactory, SoftDeletes;

    protected function casts(): array
    {
        return [
            'confirmed_on' => 'date',
            'deleted_at' => 'datetime',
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
     * @return BelongsTo<BookCopy, $this>
     */
    public function bookCopy(): BelongsTo
    {
        return $this->belongsTo(BookCopy::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function deletedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'deleted_by_id');
    }
}
