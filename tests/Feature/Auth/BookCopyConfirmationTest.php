<?php

use App\Enums\BookHistoryActionEnum;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookCopyConfirmation;
use App\Models\BookCopyWriteOff;
use App\Models\Library;
use App\Models\User;
use App\Services\BookCopyWriteOffService;

test('a copy keeps multiple confirmations and resolves the latest active one', function () {
    $library = Library::factory()->create();
    $book = Book::factory()->for($library)->create();
    $copy = BookCopy::factory()->for($library)->for($book)->create();

    $older = BookCopyConfirmation::factory()->forCopy($copy)->create([
        'confirmed_on' => '2026-01-10',
    ]);
    $newer = BookCopyConfirmation::factory()->forCopy($copy)->create([
        'confirmed_on' => '2026-03-05',
    ]);

    expect($copy->confirmations()->count())->toBe(2)
        ->and($copy->lastConfirmation?->id)->toBe($newer->id);

    $newer->delete();
    $copy->refresh();

    expect(BookCopyConfirmation::withTrashed()->count())->toBe(2)
        ->and($copy->confirmations()->count())->toBe(1)
        ->and($copy->lastConfirmation?->id)->toBe($older->id);
});

test('a write-off exposes both legacy reason flags independently', function () {
    $library = Library::factory()->create();
    $book = Book::factory()->for($library)->create();
    $copy = BookCopy::factory()->for($library)->for($book)->create();

    $writeOff = BookCopyWriteOff::factory()
        ->forCopy($copy)
        ->withFlags(true, true)
        ->create();

    $writeOff->refresh();

    expect($writeOff->out_of_date)->toBeTrue()
        ->and($writeOff->unusable)->toBeTrue();
});

test('the write-off service records the legacy reason flag', function () {
    $library = Library::factory()->create();
    $book = Book::factory()->for($library)->create();
    $copy = BookCopy::factory()->for($library)->for($book)->create();
    $actor = User::factory()->create();

    $writeOff = app(BookCopyWriteOffService::class)->writeOff(
        $copy,
        true,
        false,
        'Neaktuelna građa.',
        null,
        $actor,
    );

    expect($writeOff->out_of_date)->toBeTrue()
        ->and($writeOff->unusable)->toBeFalse();
});

test('book history actions expose stable values', function () {
    expect(BookHistoryActionEnum::CopyConfirmed->value)->toBe('copy_confirmed')
        ->and(BookHistoryActionEnum::CopyConfirmationDeleted->value)->toBe('copy_confirmation_deleted')
        ->and(BookHistoryActionEnum::WriteOffReasonsChanged->value)->toBe('write_off_reasons_changed');
});

test('book history actions expose labels for the enum to array helpers', function () {
    expect(BookHistoryActionEnum::toArrayWithValue())
        ->toHaveKey('copy_confirmed')
        ->and(BookHistoryActionEnum::CopyConfirmed->getLabel())->not->toBeEmpty();
});
