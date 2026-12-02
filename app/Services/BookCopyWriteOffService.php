<?php

namespace App\Services;

use App\Models\BookCopy;
use App\Models\BookCopyWriteOff;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Otpis fizickih jedinica (append-only istorija) i napomena o pogresnom
 * zavodjenju (rec_error).
 */
class BookCopyWriteOffService
{
    public function writeOff(
        BookCopy $copy,
        bool $outOfDate,
        bool $unusable,
        ?string $notice,
        ?string $occurredAt,
        User $actor,
    ): BookCopyWriteOff {
        if (! $outOfDate && ! $unusable) {
            throw ValidationException::withMessages([
                'out_of_date' => __('validation.custom.book_copy_write_off_reason_required'),
            ]);
        }

        if ($copy->trashed()) {
            throw ValidationException::withMessages([
                'write_off' => __('validation.custom.book_copy_book_mismatch'),
            ]);
        }

        if ($copy->borrowed) {
            throw ValidationException::withMessages([
                'write_off' => __('validation.custom.book_copy_borrowed'),
            ]);
        }

        if ($copy->reserved) {
            throw ValidationException::withMessages([
                'write_off' => __('validation.custom.book_copy_reserved'),
            ]);
        }

        if ($copy->writeOffs()->whereNull('cancelled_at')->exists()) {
            throw ValidationException::withMessages([
                'write_off' => __('validation.custom.book_copy_duplicate_order_number'),
            ]);
        }

        return DB::transaction(fn (): BookCopyWriteOff => BookCopyWriteOff::create([
            'book_copy_id' => $copy->id,
            'book_id' => $copy->book_id,
            'order_number' => $copy->order_number,
            'library_id' => $copy->library_id,
            'out_of_date' => $outOfDate,
            'unusable' => $unusable,
            'occurred_at' => $occurredAt ?? now()->toDateString(),
            'notice' => $notice,
            'created_by_id' => $actor->id,
        ]));
    }

    public function cancel(BookCopy $copy, User $actor): void
    {
        $active = $copy->writeOffs()->whereNull('cancelled_at')->first();

        if ($active === null) {
            throw ValidationException::withMessages([
                'write_off' => __('validation.custom.book_copy_book_mismatch'),
            ]);
        }

        $active->update([
            'cancelled_at' => now(),
            'cancelled_by_id' => $actor->id,
        ]);
    }

    public function setRecError(BookCopy $copy, bool $recError, ?string $notice): BookCopy
    {
        $copy->update([
            'rec_error' => $recError,
            'rec_error_notice' => $recError ? $notice : null,
        ]);

        return $copy;
    }
}
