<?php

namespace App\Models;

use App\Enums\ImportFailureStageEnum;
use App\Enums\ImportRowStatusEnum;
use App\Enums\UserImportFailureEnum;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_import_id',
    'row_number',
    'raw_payload',
    'input_overrides',
    'input_version',
    'resolved_payload',
    'field_sources',
    'first_name',
    'last_name',
    'username',
    'email',
    'jmbg',
    'class_name',
    'tags',
    'status',
    'failure_stage',
    'failure_code',
    'failure_message',
    'attempts',
    'completed_attempts',
    'processing_requested_at',
    'user_id',
    'class_id',
    'bar_code',
    'processed_at',
])]
class UserImportRow extends Model
{
    protected function casts(): array
    {
        return [
            'row_number' => 'integer',
            'input_version' => 'integer',
            'status' => ImportRowStatusEnum::class,
            'failure_stage' => ImportFailureStageEnum::class,
            'failure_code' => UserImportFailureEnum::class,
            'raw_payload' => 'array',
            'input_overrides' => 'array',
            'resolved_payload' => 'array',
            'field_sources' => 'array',
            'tags' => 'array',
            'attempts' => 'integer',
            'completed_attempts' => 'integer',
            'user_id' => 'integer',
            'class_id' => 'integer',
            'processing_requested_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<UserImport, $this>
     */
    public function userImport(): BelongsTo
    {
        return $this->belongsTo(UserImport::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<SchoolClass, $this>
     */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }
}
