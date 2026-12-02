<?php

namespace App\Http\Resources;

use App\Models\BookCopyConfirmation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin BookCopyConfirmation
 */
class BookCopyConfirmationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'book_copy_id' => $this->book_copy_id,
            'confirmed_on' => $this->confirmed_on?->toDateString(),
            'confirmed_on_formatted' => $this->confirmed_on?->format('d.m.Y.'),
            'created_by' => $this->whenLoaded('createdBy', fn () => $this->createdBy?->displayName()),
            'created_at' => $this->created_at?->format('d.m.Y. H:i'),
        ];
    }
}
