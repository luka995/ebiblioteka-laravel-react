<?php

namespace App\Http\Resources;

use App\Enums\ImportRowStatusEnum;
use App\Models\UserImportRow;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin UserImportRow
 */
class UserImportRowResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'row_number' => $this->row_number,
            'status' => $this->status->value,
            'status_label' => $this->status->getLabel(),
            'raw_payload' => $this->raw_payload,
            'input_overrides' => $this->input_overrides ?? [],
            'input_version' => $this->input_version,
            'effective_input' => array_replace($this->raw_payload, $this->input_overrides ?? []),
            'resolved_payload' => $this->resolved_payload,
            'field_sources' => $this->field_sources,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'username' => $this->username,
            'email' => $this->email,
            'jmbg' => $this->jmbg,
            'class_name' => $this->schoolClass?->name ?? $this->class_name,
            'class_id' => $this->class_id,
            'tags' => $this->tags ?? [],
            'bar_code' => $this->status === ImportRowStatusEnum::Imported
                ? ($this->bar_code ?? $this->user?->bar_code)
                : null,
            'user_id' => $this->user_id,
            'assigned_user' => $this->user?->displayName(),
            'failure_stage' => $this->failure_stage?->value,
            'failure_stage_label' => $this->failure_stage?->getLabel(),
            'failure_code' => $this->failure_code?->value,
            'failure_code_label' => $this->failure_code?->getLabel(),
            'failure_message' => $this->failure_message,
            'attempts' => $this->attempts,
            'completed_attempts' => $this->completed_attempts,
            'processed_at' => $this->processed_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
