<?php

namespace App\Services;

use App\Enums\BookHistoryActionEnum;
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
    public function __construct(private readonly BookHistoryService $history) {}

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

        return DB::transaction(fn (): BookCopyWriteOff => $this->createWithHistory(
            $copy,
            $outOfDate,
            $unusable,
            $notice,
            $occurredAt,
            $actor,
        ));
    }

    private function createWithHistory(
        BookCopy $copy,
        bool $outOfDate,
        bool $unusable,
        ?string $notice,
        ?string $occurredAt,
        User $actor,
    ): BookCopyWriteOff {
        $writeOff = BookCopyWriteOff::create([
            'book_copy_id' => $copy->id,
            'book_id' => $copy->book_id,
            'order_number' => $copy->order_number,
            'library_id' => $copy->library_id,
            'out_of_date' => $outOfDate,
            'unusable' => $unusable,
            'occurred_at' => $occurredAt ?? now()->toDateString(),
            'notice' => $notice,
            'created_by_id' => $actor->id,
        ]);

        $this->history->recordCopyAction(
            $copy,
            BookHistoryActionEnum::WriteOffCreated,
            $actor,
            [
                'write_off_id' => $writeOff->id,
                'out_of_date' => $outOfDate,
                'unusable' => $unusable,
                'occurred_at' => $writeOff->occurred_at?->toDateString(),
                'notice' => $notice,
            ],
        );

        return $writeOff;
    }

    /**
     * @param  array{out_of_date?: bool, unusable?: bool, notice?: ?string, occurred_at?: ?string}  $changes
     */
    public function updateReasons(BookCopy $copy, array $changes, User $actor): BookCopyWriteOff
    {
        $active = $copy->writeOffs()->whereNull('cancelled_at')->first();

        if ($active === null) {
            throw ValidationException::withMessages([
                'write_off' => __('validation.custom.book_copy_write_off_not_active'),
            ]);
        }

        $outOfDate = array_key_exists('out_of_date', $changes)
            ? (bool) $changes['out_of_date']
            : (bool) $active->out_of_date;

        $unusable = array_key_exists('unusable', $changes)
            ? (bool) $changes['unusable']
            : (bool) $active->unusable;

        if (! $outOfDate && ! $unusable) {
            throw ValidationException::withMessages([
                'out_of_date' => __('validation.custom.book_copy_write_off_reason_required'),
            ]);
        }

        $before = [
            'out_of_date' => (bool) $active->out_of_date,
            'unusable' => (bool) $active->unusable,
        ];

        $attributes = [
            'out_of_date' => $outOfDate,
            'unusable' => $unusable,
        ];

        if (array_key_exists('notice', $changes)) {
            $attributes['notice'] = $changes['notice'];
        }

        if (array_key_exists('occurred_at', $changes)) {
            $attributes['occurred_at'] = $changes['occurred_at'];
        }

        return DB::transaction(function () use ($active, $copy, $actor, $attributes, $before, $outOfDate, $unusable, $changes): BookCopyWriteOff {
            $active->update($attributes);

            $this->history->recordCopyAction(
                $copy,
                BookHistoryActionEnum::WriteOffReasonsChanged,
                $actor,
                [
                    'write_off_id' => $active->id,
                    'before' => $before,
                    'after' => [
                        'out_of_date' => $outOfDate,
                        'unusable' => $unusable,
                    ],
                    'changed' => array_keys($changes),
                ],
            );

            return $active;
        });
    }

    public function cancel(BookCopy $copy, User $actor): void
    {
        $active = $copy->writeOffs()->whereNull('cancelled_at')->first();

        if ($active === null) {
            throw ValidationException::withMessages([
                'write_off' => __('validation.custom.book_copy_book_mismatch'),
            ]);
        }

        DB::transaction(function () use ($active, $copy, $actor): void {
            $active->update([
                'cancelled_at' => now(),
                'cancelled_by_id' => $actor->id,
            ]);

            $this->history->recordCopyAction(
                $copy,
                BookHistoryActionEnum::WriteOffCancelled,
                $actor,
                [
                    'write_off_id' => $active->id,
                    'out_of_date' => (bool) $active->out_of_date,
                    'unusable' => (bool) $active->unusable,
                ],
            );
        });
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
