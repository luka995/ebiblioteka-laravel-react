<?php

namespace App\Services;

use App\DTOs\RevisionReportDTO;
use App\Models\BookCopy;
use App\Models\Library;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Upiti za legacy-style revizijski zapisnik.
 *
 * Pravila su preuzeta iz `BookCopyRepository` legacy aplikacije:
 * - `NumberCopies`, `NumberDeletedCopiesBeforeFrom`, `NotFoundCopies`,
 * - `NumberNotReturnedCopies`, `ConfirmedCopies`,
 * - `NumberDeletedCopiesWithReason`, `NumberRecErrorCopies`.
 *
 * "Nije nađena" se izvodi iz odsustva potvrde u periodu, uz isključivanje
 * pozajmljenih, otpisanih i `rec_error` jedinica.
 */
final class RevisionReportQueryService
{
    public function build(Library $library, string $from, string $to): RevisionReportDTO
    {
        $countCopiesInventar = $this->base($library)
            ->where('rec_error', false)
            ->where(function (Builder $query) use ($from, $to): void {
                $query
                    ->whereHas('confirmations', fn (Builder $confirmation) => $this->confirmedInPeriod($confirmation, $from, $to))
                    ->orWhereHas('activeWriteOff', fn (Builder $writeOff) => $this->writtenOffInPeriod($writeOff, $from, $to));
            })
            ->count();

        $countDeletedCopiesBeforeFrom = $this->base($library)
            ->where('rec_error', false)
            ->whereHas('activeWriteOff', fn (Builder $writeOff) => $writeOff->whereDate('occurred_at', '<=', $from))
            ->count();

        $countOutOfPlaceCopies = $this->base($library)
            ->where('rec_error', false)
            ->where('borrowed', false)
            ->whereDoesntHave('activeWriteOff')
            ->whereDoesntHave('confirmations', fn (Builder $confirmation) => $this->confirmedInPeriod($confirmation, $from, $to))
            ->count();

        $countNotReturnedCopies = $this->base($library)
            ->where('rec_error', false)
            ->whereDoesntHave('activeWriteOff')
            ->whereHas('activeBorrow', fn (Builder $borrow) => $this->borrowedInPeriod($borrow, $from, $to))
            ->count();

        $countFondNow = $this->base($library)
            ->where('rec_error', false)
            ->whereDoesntHave('activeWriteOff')
            ->whereHas('confirmations', fn (Builder $confirmation) => $this->confirmedInPeriod($confirmation, $from, $to))
            ->count();

        $countUnusableCopies = $this->base($library)
            ->where('rec_error', false)
            ->whereHas('activeWriteOff', fn (Builder $writeOff) => $this->writtenOffInPeriod($writeOff, $from, $to)->where('unusable', true))
            ->count();

        $countOutOfDateCopies = $this->base($library)
            ->where('rec_error', false)
            ->whereHas('activeWriteOff', fn (Builder $writeOff) => $this->writtenOffInPeriod($writeOff, $from, $to)->where('out_of_date', true))
            ->count();

        $countRecErrorCopies = $this->base($library)
            ->where('rec_error', true)
            ->whereDoesntHave('activeWriteOff')
            ->count();

        return new RevisionReportDTO(
            library: $library,
            from: $from,
            to: $to,
            countCopiesInventar: $countCopiesInventar,
            countDeletedCopiesBeforeFrom: $countDeletedCopiesBeforeFrom,
            countOutOfPlaceCopies: $countOutOfPlaceCopies,
            countNotReturnedCopies: $countNotReturnedCopies,
            countFondNow: $countFondNow,
            countUnusableCopies: $countUnusableCopies,
            countOutOfDateCopies: $countOutOfDateCopies,
            countRecErrorCopies: $countRecErrorCopies,
            outOfPlaceCopies: $this->outOfPlaceCopies($library, $from, $to),
            unusableCopies: $this->reasonCopies($library, $from, $to, 'unusable'),
            outOfDateCopies: $this->reasonCopies($library, $from, $to, 'out_of_date'),
            notReturnedCopies: $this->notReturnedCopies($library, $from, $to),
            recErrorCopies: $this->recErrorCopies($library),
            confirmedCopies: $this->confirmedCopies($library, $from, $to),
        );
    }

    /**
     * @return Builder<BookCopy>
     */
    private function base(Library $library): Builder
    {
        return BookCopy::query()
            ->where('library_id', $library->id)
            ->whereHas('book', fn (Builder $query) => $query->whereNull('books.deleted_at'));
    }

    /**
     * @param  Builder<BookCopy>  $query
     * @return Builder<BookCopy>
     */
    private function ordered(Builder $query): Builder
    {
        return $query
            ->orderByRaw('CAST(order_number AS BIGINT)')
            ->orderBy('order_number')
            ->orderBy('id');
    }

    /**
     * @param  Builder<BookCopy>  $query
     * @return Builder<BookCopy>
     */
    private function withDetails(Builder $query, bool $withConfirmations = false): Builder
    {
        $relations = ['book.authors', 'activeWriteOff'];

        if ($withConfirmations) {
            $relations['confirmations'] = fn ($confirmations) => $confirmations
                ->orderByDesc('confirmed_on')
                ->orderByDesc('id');
        }

        return $query->with($relations);
    }

    private function confirmedInPeriod(Builder $query, string $from, string $to): Builder
    {
        return $query->whereBetween('confirmed_on', [$from, $to]);
    }

    private function writtenOffInPeriod(Builder $query, string $from, string $to): Builder
    {
        return $query->whereBetween('occurred_at', [$from, $to]);
    }

    private function borrowedInPeriod(Builder $query, string $from, string $to): Builder
    {
        return $query
            ->whereDate('from_date', '>=', $from)
            ->whereDate('from_date', '<=', $to);
    }

    /**
     * @return Collection<int, BookCopy>
     */
    private function outOfPlaceCopies(Library $library, string $from, string $to): Collection
    {
        return $this->ordered(
            $this->withDetails(
                $this->base($library)
                    ->where('rec_error', false)
                    ->where('borrowed', false)
                    ->whereDoesntHave('activeWriteOff')
                    ->whereDoesntHave('confirmations', fn (Builder $confirmation) => $this->confirmedInPeriod($confirmation, $from, $to)),
            ),
        )->get();
    }

    /**
     * @return Collection<int, BookCopy>
     */
    private function reasonCopies(Library $library, string $from, string $to, string $reason): Collection
    {
        return $this->ordered(
            $this->withDetails(
                $this->base($library)
                    ->where('rec_error', false)
                    ->whereHas('activeWriteOff', fn (Builder $writeOff) => $this->writtenOffInPeriod($writeOff, $from, $to)->where($reason, true)),
            ),
        )->get();
    }

    /**
     * @return Collection<int, BookCopy>
     */
    private function notReturnedCopies(Library $library, string $from, string $to): Collection
    {
        return $this->ordered(
            $this->withDetails(
                $this->base($library)
                    ->where('rec_error', false)
                    ->whereDoesntHave('activeWriteOff')
                    ->whereHas('activeBorrow', fn (Builder $borrow) => $this->borrowedInPeriod($borrow, $from, $to)),
            ),
        )->get();
    }

    /**
     * @return Collection<int, BookCopy>
     */
    private function recErrorCopies(Library $library): Collection
    {
        return $this->ordered(
            $this->withDetails(
                $this->base($library)
                    ->where('rec_error', true)
                    ->whereDoesntHave('activeWriteOff'),
            ),
        )->get();
    }

    /**
     * @return Collection<int, BookCopy>
     */
    private function confirmedCopies(Library $library, string $from, string $to): Collection
    {
        return $this->ordered(
            $this->withDetails(
                $this->base($library)
                    ->where('rec_error', false)
                    ->whereDoesntHave('activeWriteOff')
                    ->whereHas('confirmations', fn (Builder $confirmation) => $this->confirmedInPeriod($confirmation, $from, $to)),
                true,
            ),
        )->get();
    }
}
