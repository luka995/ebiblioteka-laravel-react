<?php

namespace App\Services;

use App\Models\BookCopy;
use App\Models\Library;
use App\Support\BarCode;

/**
 * Pronalazenje fizicke jedinice za revizijsko skeniranje.
 */
class BookCopyLookupService
{
    public function find(Library $library, string $barcode): ?BookCopy
    {
        $barcode = trim($barcode);

        $copy = BookCopy::query()
            ->with(['book.authors', 'activeWriteOff', 'lastConfirmation.createdBy'])
            ->where('library_id', $library->id)
            ->where('barcode', BarCode::normalizeScanInput($barcode))
            ->first();

        if ($copy instanceof BookCopy) {
            return $copy;
        }

        // Rucni unos moze da bude inventarni broj umesto barkoda.
        return BookCopy::query()
            ->with(['book.authors', 'activeWriteOff', 'lastConfirmation.createdBy'])
            ->where('library_id', $library->id)
            ->where('order_number', $barcode)
            ->first();
    }

    public function confirmedToday(BookCopy $copy): bool
    {
        return $copy->confirmations()
            ->whereDate('confirmed_on', now()->toDateString())
            ->exists();
    }
}
