<?php

namespace App\Http\Resources;

use App\Enums\RevisionReportStatus;
use App\Http\Resources\Concerns\InteractsWithResourceAbilities;
use App\Models\RevisionReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin RevisionReport
 */
class RevisionReportResource extends JsonResource
{
    use InteractsWithResourceAbilities;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $status = $this->status instanceof RevisionReportStatus
            ? $this->status
            : RevisionReportStatus::from((string) $this->status);

        return [
            'id' => $this->id,
            'library_id' => $this->library_id,
            'library_name' => $this->whenLoaded('library', fn () => $this->library?->name),
            'requested_by' => $this->whenLoaded('user', fn () => $this->user?->name),
            'status' => $status->value,
            'status_label' => $status->getLabel(),
            'from_date' => $this->from_date?->format('d.m.Y.'),
            'to_date' => $this->to_date?->format('d.m.Y.'),
            'file_size' => $this->file_size,
            'locale' => $this->locale,
            'started_at' => $this->started_at?->format('d.m.Y. H:i'),
            'finished_at' => $this->finished_at?->format('d.m.Y. H:i'),
            'failure_reason' => $this->failure_reason,
            'created_at' => $this->created_at?->format('d.m.Y. H:i'),
            'can' => $this->abilities($request->user(), ['view', 'download', 'delete']),
        ];
    }
}
