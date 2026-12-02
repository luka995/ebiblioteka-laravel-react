<?php

namespace App\Models;

use App\Enums\RevisionReportStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Zahtev za generisanje PDF revizijskog izveštaja.
 *
 * Fajl se cuva na privatnom `inventory` disku i dostupan je isključivo kroz
 * autorizovani download endpoint.
 */
#[Fillable([
    'library_id',
    'user_id',
    'status',
    'from_date',
    'to_date',
    'file_path',
    'file_size',
    'locale',
    'started_at',
    'finished_at',
    'failure_reason',
])]
class RevisionReport extends Model
{
    protected function casts(): array
    {
        return [
            'status' => RevisionReportStatus::class,
            'from_date' => 'date',
            'to_date' => 'date',
            'file_size' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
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

    public function isCompleted(): bool
    {
        return $this->status === RevisionReportStatus::Completed;
    }

    public function isInProgress(): bool
    {
        return $this->status instanceof RevisionReportStatus && $this->status->isInProgress();
    }
}
