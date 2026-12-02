<?php

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookCopyConfirmation;
use App\Models\Borrow;
use App\Models\Library;
use App\Models\User;
use App\Services\BookCopyWriteOffService;
use App\Services\RevisionReportQueryService;

function revisionReportLibrary(): Library
{
    return Library::factory()->create();
}

function revisionReportBook(Library $library): Book
{
    return Book::factory()->for($library)->create();
}

function revisionReportCopy(Book $book, array $attributes = []): BookCopy
{
    return BookCopy::factory()->for($book->library)->for($book)->create($attributes);
}

test('confirmed copies are in the fund and unconfirmed copies are not found', function () {
    $library = revisionReportLibrary();
    $book = revisionReportBook($library);
    $confirmed = revisionReportCopy($book);
    $missing = revisionReportCopy($book);

    BookCopyConfirmation::factory()->forCopy($confirmed)->create([
        'confirmed_on' => '2026-03-01',
    ]);

    $report = app(RevisionReportQueryService::class)->build($library, '2026-01-01', '2026-12-31');

    expect($report->countFondNow)->toBe(1)
        ->and($report->countCopiesInventar)->toBe(1)
        ->and($report->countOutOfPlaceCopies)->toBe(1)
        ->and($report->confirmedCopies->pluck('id')->all())->toBe([$confirmed->id])
        ->and($report->outOfPlaceCopies->pluck('id')->all())->toBe([$missing->id]);
});

test('a borrowed copy is not reported as missing and is counted as not returned', function () {
    $library = revisionReportLibrary();
    $book = revisionReportBook($library);
    $copy = revisionReportCopy($book, ['borrowed' => true]);
    $member = User::factory()->create();

    Borrow::create([
        'library_id' => $library->id,
        'user_id' => $member->id,
        'book_id' => $book->id,
        'book_copy_id' => $copy->id,
        'from_date' => '2026-03-01',
        'valid_till' => '2026-03-15',
        'returned' => false,
    ]);

    $report = app(RevisionReportQueryService::class)->build($library, '2026-01-01', '2026-12-31');

    expect($report->countOutOfPlaceCopies)->toBe(0)
        ->and($report->countNotReturnedCopies)->toBe(1)
        ->and($report->notReturnedCopies->pluck('id')->all())->toBe([$copy->id]);
});

test('a written-off copy is not missing and is counted by both legacy reasons', function () {
    $library = revisionReportLibrary();
    $book = revisionReportBook($library);
    $copy = revisionReportCopy($book);
    $admin = User::factory()->superAdmin()->create();

    app(BookCopyWriteOffService::class)->writeOff(
        $copy,
        true,
        true,
        'Otpis u reviziji.',
        '2026-06-01',
        $admin,
    );

    $report = app(RevisionReportQueryService::class)->build($library, '2026-01-01', '2026-12-31');

    expect($report->countOutOfPlaceCopies)->toBe(0)
        ->and($report->countCopiesInventar)->toBe(1)
        ->and($report->countUnusableCopies)->toBe(1)
        ->and($report->countOutOfDateCopies)->toBe(1)
        ->and($report->unusableCopies->pluck('id')->all())->toBe([$copy->id])
        ->and($report->outOfDateCopies->pluck('id')->all())->toBe([$copy->id]);
});

test('a record-error copy is excluded from missing and counted separately', function () {
    $library = revisionReportLibrary();
    $book = revisionReportBook($library);
    $copy = revisionReportCopy($book, ['rec_error' => true]);

    $report = app(RevisionReportQueryService::class)->build($library, '2026-01-01', '2026-12-31');

    expect($report->countOutOfPlaceCopies)->toBe(0)
        ->and($report->countRecErrorCopies)->toBe(1)
        ->and($report->countCopiesInventar)->toBe(0)
        ->and($report->recErrorCopies->pluck('id')->all())->toBe([$copy->id]);
});

test('a write-off before the period counts as previously deleted', function () {
    $library = revisionReportLibrary();
    $book = revisionReportBook($library);
    $copy = revisionReportCopy($book);
    $admin = User::factory()->superAdmin()->create();

    app(BookCopyWriteOffService::class)->writeOff(
        $copy,
        false,
        true,
        null,
        '2025-12-31',
        $admin,
    );

    $report = app(RevisionReportQueryService::class)->build($library, '2026-01-01', '2026-12-31');

    expect($report->countDeletedCopiesBeforeFrom)->toBe(1)
        ->and($report->countCopiesInventar)->toBe(0)
        ->and($report->countOutOfPlaceCopies)->toBe(0);
});

test('a confirmation outside the period does not count as a found copy', function () {
    $library = revisionReportLibrary();
    $book = revisionReportBook($library);
    $copy = revisionReportCopy($book);

    BookCopyConfirmation::factory()->forCopy($copy)->create([
        'confirmed_on' => '2025-12-31',
    ]);

    $report = app(RevisionReportQueryService::class)->build($library, '2026-01-01', '2026-12-31');

    expect($report->countFondNow)->toBe(0)
        ->and($report->countOutOfPlaceCopies)->toBe(1)
        ->and($report->countCopiesInventar)->toBe(0);
});
