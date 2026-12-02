<?php

namespace App\Services;

use App\Enums\BookHistoryActionEnum;
use App\Models\BookCopy;
use App\Models\BookCopyConfirmation;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Potvrde ispravnosti fizickih jedinica tokom revizije.
 */
class BookCopyConfirmationService
{
    public function __construct(private readonly BookHistoryService $history) {}

    public function confirm(BookCopy $copy, ?string $confirmedOn, User $actor): BookCopyConfirmation
    {
        $this->ensureConfirmable($copy);

        return DB::transaction(function () use ($copy, $confirmedOn, $actor): BookCopyConfirmation {
            $confirmation = BookCopyConfirmation::create([
                'library_id' => $copy->library_id,
                'book_copy_id' => $copy->id,
                'confirmed_on' => $confirmedOn ?? now()->toDateString(),
                'created_by_id' => $actor->id,
            ]);

            $this->history->recordCopyAction(
                $copy,
                BookHistoryActionEnum::CopyConfirmed,
                $actor,
                [
                    'confirmation_id' => $confirmation->id,
                    'confirmed_on' => $confirmation->confirmed_on?->toDateString(),
                ],
            );

            return $confirmation;
        });
    }

    public function delete(BookCopy $copy, BookCopyConfirmation $confirmation, User $actor): void
    {
        if ($confirmation->book_copy_id !== $copy->id) {
            throw ValidationException::withMessages([
                'confirmation' => __('validation.custom.book_copy_confirmation_not_found'),
            ]);
        }

        if ($confirmation->trashed()) {
            throw ValidationException::withMessages([
                'confirmation' => __('validation.custom.book_copy_confirmation_not_found'),
            ]);
        }

        DB::transaction(function () use ($copy, $confirmation, $actor): void {
            $confirmedOn = $confirmation->confirmed_on?->toDateString();

            $confirmation->update(['deleted_by_id' => $actor->id]);
            $confirmation->delete();

            $this->history->recordCopyAction(
                $copy,
                BookHistoryActionEnum::CopyConfirmationDeleted,
                $actor,
                [
                    'confirmation_id' => $confirmation->id,
                    'confirmed_on' => $confirmedOn,
                ],
            );
        });
    }

    /**
     * @return Collection<int, BookCopyConfirmation>
     */
    public function forCopy(BookCopy $copy): Collection
    {
        return $copy->confirmations()
            ->with('createdBy')
            ->orderByDesc('confirmed_on')
            ->orderByDesc('id')
            ->get();
    }

    private function ensureConfirmable(BookCopy $copy): void
    {
        if ($copy->trashed()) {
            throw ValidationException::withMessages([
                'confirmation' => __('validation.custom.book_copy_book_mismatch'),
            ]);
        }

        if ($copy->isWrittenOff()) {
            throw ValidationException::withMessages([
                'confirmation' => __('validation.custom.book_copy_confirmation_written_off'),
            ]);
        }

        if ($copy->rec_error) {
            throw ValidationException::withMessages([
                'confirmation' => __('validation.custom.book_copy_confirmation_rec_error'),
            ]);
        }
    }
}
