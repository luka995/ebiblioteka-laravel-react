<?php

namespace App\Enums;

use App\Enums\Traits\EnumToArray;

/**
 * Akcije u append-only audit istoriji knjiga i fizickih jedinica.
 *
 * Vrednosti se cuvaju kao string u `book_history.action`; enum se koristi za
 * pisanje i prikaz labela, dok citanje tolerise i nepoznate legacy akcije.
 */
enum BookHistoryActionEnum: string
{
    use EnumToArray;

    case Borrow = 'borrow';
    case Return = 'return';
    case Reservation = 'reservation';
    case ReservationCancel = 'reservation_cancel';
    case ReservationExpired = 'reservation_expired';
    case ReservationFulfilled = 'reservation_fulfilled';
    case CopyConfirmed = 'copy_confirmed';
    case CopyConfirmationDeleted = 'copy_confirmation_deleted';
    case WriteOffCreated = 'write_off_created';
    case WriteOffCancelled = 'write_off_cancelled';
    case WriteOffReasonsChanged = 'write_off_reasons_changed';

    public function getLabel(): string
    {
        return __('history.actions.'.$this->value);
    }
}
