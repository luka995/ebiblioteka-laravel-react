<?php

namespace App\DTOs;

use App\Models\BookCopy;
use App\Models\Library;
use Illuminate\Database\Eloquent\Collection;

/**
 * Podaci za legacy-style zapisnik o reviziji bibliotečke građe.
 */
final readonly class RevisionReportDTO
{
    /**
     * @param  Collection<int, BookCopy>  $outOfPlaceCopies
     * @param  Collection<int, BookCopy>  $unusableCopies
     * @param  Collection<int, BookCopy>  $outOfDateCopies
     * @param  Collection<int, BookCopy>  $notReturnedCopies
     * @param  Collection<int, BookCopy>  $recErrorCopies
     * @param  Collection<int, BookCopy>  $confirmedCopies
     */
    public function __construct(
        public Library $library,
        public string $from,
        public string $to,
        public int $countCopiesInventar,
        public int $countDeletedCopiesBeforeFrom,
        public int $countOutOfPlaceCopies,
        public int $countNotReturnedCopies,
        public int $countFondNow,
        public int $countUnusableCopies,
        public int $countOutOfDateCopies,
        public int $countRecErrorCopies,
        public Collection $outOfPlaceCopies,
        public Collection $unusableCopies,
        public Collection $outOfDateCopies,
        public Collection $notReturnedCopies,
        public Collection $recErrorCopies,
        public Collection $confirmedCopies,
    ) {}
}
