<?php

use App\Enums\BookHistoryActionEnum;
use App\Enums\LibraryRole;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookCopyConfirmation;
use App\Models\BookCopyWriteOff;
use App\Models\BookHistory;
use App\Models\Library;
use App\Models\User;
use App\Services\BookCopyWriteOffService;
use App\Support\BarCode;

function confirmationHeaders(): array
{
    return [
        'Origin' => 'http://localhost:3001',
        'Accept' => 'application/json',
    ];
}

function confirmationLibrary(): Library
{
    return Library::factory()->create();
}

function confirmationBook(Library $library): Book
{
    return Book::factory()->for($library)->create();
}

function confirmationCopy(Book $book): BookCopy
{
    return BookCopy::factory()->for($book->library)->for($book)->create();
}

function confirmationStaff(Library $library, LibraryRole $role = LibraryRole::Librarian): User
{
    $user = User::factory()->create();
    $user->libraries()->attach($library->id, ['role' => $role->value]);

    return $user;
}

test('staff can confirm a copy and the action is written to history', function () {
    $library = confirmationLibrary();
    $admin = User::factory()->superAdmin()->create();
    $this->withSession(['active_library_id' => $library->id]);
    $copy = confirmationCopy(confirmationBook($library));

    $response = $this->actingAs($admin)->postJson(
        "/api/v1/book-copies/{$copy->id}/confirmations",
        ['confirmed_on' => '2026-03-05'],
        confirmationHeaders(),
    );

    $response->assertCreated()
        ->assertJsonPath('data.confirmed_on', '2026-03-05')
        ->assertJsonPath('data.confirmed_on_formatted', '05.03.2026.');

    $confirmation = BookCopyConfirmation::firstOrFail();

    expect($confirmation->book_copy_id)->toBe($copy->id)
        ->and($confirmation->library_id)->toBe($library->id)
        ->and($confirmation->created_by_id)->toBe($admin->id)
        ->and(BookHistory::where('book_copy_id', $copy->id)
            ->where('action', BookHistoryActionEnum::CopyConfirmed->value)
            ->exists())->toBeTrue();
});

test('a confirmation defaults to today and multiple confirmations are allowed', function () {
    $library = confirmationLibrary();
    $admin = User::factory()->superAdmin()->create();
    $this->withSession(['active_library_id' => $library->id]);
    $copy = confirmationCopy(confirmationBook($library));

    $this->actingAs($admin)->postJson(
        "/api/v1/book-copies/{$copy->id}/confirmations",
        [],
        confirmationHeaders(),
    )->assertCreated()
        ->assertJsonPath('data.confirmed_on', now()->toDateString());

    $this->actingAs($admin)->postJson(
        "/api/v1/book-copies/{$copy->id}/confirmations",
        ['confirmed_on' => '2026-02-01'],
        confirmationHeaders(),
    )->assertCreated();

    expect($copy->confirmations()->count())->toBe(2);
});

test('a written-off copy cannot be confirmed', function () {
    $library = confirmationLibrary();
    $admin = User::factory()->superAdmin()->create();
    $this->withSession(['active_library_id' => $library->id]);
    $copy = confirmationCopy(confirmationBook($library));

    app(BookCopyWriteOffService::class)->writeOff($copy, false, true, null, null, $admin);

    $this->actingAs($admin)->postJson(
        "/api/v1/book-copies/{$copy->id}/confirmations",
        [],
        confirmationHeaders(),
    )->assertUnprocessable()
        ->assertJsonValidationErrors('confirmation');
});

test('a record-error copy cannot be confirmed', function () {
    $library = confirmationLibrary();
    $admin = User::factory()->superAdmin()->create();
    $this->withSession(['active_library_id' => $library->id]);
    $copy = confirmationCopy(confirmationBook($library));
    $copy->update(['rec_error' => true]);

    $this->actingAs($admin)->postJson(
        "/api/v1/book-copies/{$copy->id}/confirmations",
        [],
        confirmationHeaders(),
    )->assertUnprocessable()
        ->assertJsonValidationErrors('confirmation');
});

test('a confirmation can be soft deleted and the deletion is written to history', function () {
    $library = confirmationLibrary();
    $admin = User::factory()->superAdmin()->create();
    $this->withSession(['active_library_id' => $library->id]);
    $copy = confirmationCopy(confirmationBook($library));

    $confirmation = BookCopyConfirmation::factory()->forCopy($copy)->create([
        'confirmed_on' => '2026-01-10',
    ]);

    $this->actingAs($admin)->deleteJson(
        "/api/v1/book-copies/{$copy->id}/confirmations/{$confirmation->id}",
        [],
        confirmationHeaders(),
    )->assertNoContent();

    $deleted = BookCopyConfirmation::withTrashed()->findOrFail($confirmation->id);

    expect($deleted->deleted_at)->not->toBeNull()
        ->and($deleted->deleted_by_id)->toBe($admin->id)
        ->and($copy->confirmations()->count())->toBe(0)
        ->and(BookHistory::where('book_copy_id', $copy->id)
            ->where('action', BookHistoryActionEnum::CopyConfirmationDeleted->value)
            ->exists())->toBeTrue();
});

test('the copy detail exposes the last confirmation and the confirm ability', function () {
    $library = confirmationLibrary();
    $admin = User::factory()->superAdmin()->create();
    $this->withSession(['active_library_id' => $library->id]);
    $copy = confirmationCopy(confirmationBook($library));

    $confirmation = BookCopyConfirmation::factory()->forCopy($copy)->create([
        'confirmed_on' => '2026-03-05',
        'created_by_id' => $admin->id,
    ]);

    $this->actingAs($admin)->getJson(
        "/api/v1/book-copies/{$copy->id}",
        confirmationHeaders(),
    )->assertOk()
        ->assertJsonPath('data.last_confirmation.id', $confirmation->id)
        ->assertJsonPath('data.last_confirmation.confirmed_on', '2026-03-05')
        ->assertJsonPath('data.last_confirmation.created_by', $admin->displayName())
        ->assertJsonPath('data.can.confirm', true)
        ->assertJsonPath('data.can.deleteConfirmation', true);
});

test('confirmation history lists previous confirmations newest first', function () {
    $library = confirmationLibrary();
    $admin = User::factory()->superAdmin()->create();
    $this->withSession(['active_library_id' => $library->id]);
    $copy = confirmationCopy(confirmationBook($library));

    $older = BookCopyConfirmation::factory()->forCopy($copy)->create(['confirmed_on' => '2026-01-10']);
    $newer = BookCopyConfirmation::factory()->forCopy($copy)->create(['confirmed_on' => '2026-02-10']);
    $deleted = BookCopyConfirmation::factory()->forCopy($copy)->create(['confirmed_on' => '2026-03-10']);
    $deleted->update(['deleted_by_id' => $admin->id]);
    $deleted->delete();

    $this->actingAs($admin)->getJson(
        "/api/v1/book-copies/{$copy->id}/confirmations",
        confirmationHeaders(),
    )->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $newer->id)
        ->assertJsonPath('data.1.id', $older->id);
});

test('only library admins and superadmins can remove confirmations', function () {
    $library = confirmationLibrary();
    $librarian = confirmationStaff($library);
    $libraryAdmin = confirmationStaff($library, LibraryRole::LibraryAdmin);
    $this->withSession(['active_library_id' => $library->id]);
    $copy = confirmationCopy(confirmationBook($library));

    $librarianConfirmation = BookCopyConfirmation::factory()->forCopy($copy)->create();
    $adminConfirmation = BookCopyConfirmation::factory()->forCopy($copy)->create();

    $this->actingAs($librarian)->deleteJson(
        "/api/v1/book-copies/{$copy->id}/confirmations/{$librarianConfirmation->id}",
        [],
        confirmationHeaders(),
    )->assertForbidden();

    expect(BookCopyConfirmation::find($librarianConfirmation->id))->not->toBeNull();

    $this->actingAs($libraryAdmin)->deleteJson(
        "/api/v1/book-copies/{$copy->id}/confirmations/{$adminConfirmation->id}",
        [],
        confirmationHeaders(),
    )->assertNoContent();

    expect(BookCopyConfirmation::find($adminConfirmation->id))->toBeNull();
});

test('lookup finds a copy by barcode and returns revision flags', function () {
    $library = confirmationLibrary();
    $admin = User::factory()->superAdmin()->create();
    $this->withSession(['active_library_id' => $library->id]);
    $copy = confirmationCopy(confirmationBook($library));

    BookCopyConfirmation::factory()->forCopy($copy)->create([
        'confirmed_on' => now()->toDateString(),
    ]);

    $this->actingAs($admin)->getJson(
        '/api/v1/book-copies/lookup?barcode='.urlencode((string) $copy->barcode),
        confirmationHeaders(),
    )->assertOk()
        ->assertJsonPath('data.id', $copy->id)
        ->assertJsonPath('data.confirmed_today', true)
        ->assertJsonPath('data.can_confirm', true)
        ->assertJsonPath('data.can_write_off', true)
        ->assertJsonPath('data.last_confirmation.confirmed_on', now()->toDateString());
});

test('lookup normalizes a twelve digit scanner input and stays inside the active library', function () {
    $library = confirmationLibrary();
    $otherLibrary = confirmationLibrary();
    $admin = User::factory()->superAdmin()->create();
    $this->withSession(['active_library_id' => $library->id]);

    $barcode = BarCode::generateFromBaseNumber('12345678901');
    $copy = confirmationCopy(confirmationBook($library));
    $copy->update(['barcode' => $barcode]);

    $foreign = confirmationCopy(confirmationBook($otherLibrary));
    $foreign->update(['barcode' => $barcode]);

    $this->actingAs($admin)->getJson(
        '/api/v1/book-copies/lookup?barcode='.urlencode(substr($barcode, 1)),
        confirmationHeaders(),
    )->assertOk()
        ->assertJsonPath('data.id', $copy->id)
        ->assertJsonPath('data.library_id', $library->id);
});

test('lookup returns not found for an unknown barcode', function () {
    $library = confirmationLibrary();
    $admin = User::factory()->superAdmin()->create();
    $this->withSession(['active_library_id' => $library->id]);

    $this->actingAs($admin)->getJson(
        '/api/v1/book-copies/lookup?barcode=9999999999999',
        confirmationHeaders(),
    )->assertNotFound();
});

test('regular users cannot lookup or confirm copies', function () {
    $library = confirmationLibrary();
    $member = User::factory()->create();
    $member->libraries()->attach($library->id, ['role' => LibraryRole::User->value]);
    $this->withSession(['active_library_id' => $library->id]);
    $copy = confirmationCopy(confirmationBook($library));

    $this->actingAs($member)->getJson(
        '/api/v1/book-copies/lookup?barcode='.urlencode((string) $copy->barcode),
        confirmationHeaders(),
    )->assertForbidden();

    $this->actingAs($member)->postJson(
        "/api/v1/book-copies/{$copy->id}/confirmations",
        [],
        confirmationHeaders(),
    )->assertForbidden();
});

test('write-off reasons can be changed through the patch endpoint', function () {
    $library = confirmationLibrary();
    $admin = User::factory()->superAdmin()->create();
    $this->withSession(['active_library_id' => $library->id]);
    $copy = confirmationCopy(confirmationBook($library));

    app(BookCopyWriteOffService::class)->writeOff($copy, false, true, null, null, $admin);

    $this->actingAs($admin)->patchJson(
        "/api/v1/book-copies/{$copy->id}/write-off",
        ['out_of_date' => true, 'unusable' => true, 'notice' => 'Oba razloga.'],
        confirmationHeaders(),
    )->assertOk()
        ->assertJsonPath('data.active_write_off.out_of_date', true)
        ->assertJsonPath('data.active_write_off.unusable', true);

    expect(BookCopyWriteOff::where('book_copy_id', $copy->id)->firstOrFail()->notice)->toBe('Oba razloga.')
        ->and(BookHistory::where('book_copy_id', $copy->id)
            ->where('action', BookHistoryActionEnum::WriteOffReasonsChanged->value)
            ->exists())->toBeTrue();
});

test('the patch endpoint rejects clearing both write-off reasons', function () {
    $library = confirmationLibrary();
    $admin = User::factory()->superAdmin()->create();
    $this->withSession(['active_library_id' => $library->id]);
    $copy = confirmationCopy(confirmationBook($library));

    app(BookCopyWriteOffService::class)->writeOff($copy, false, true, null, null, $admin);

    $this->actingAs($admin)->patchJson(
        "/api/v1/book-copies/{$copy->id}/write-off",
        ['out_of_date' => false, 'unusable' => false],
        confirmationHeaders(),
    )->assertUnprocessable()
        ->assertJsonValidationErrors('out_of_date');

    expect(BookCopyWriteOff::where('book_copy_id', $copy->id)->firstOrFail()->unusable)->toBeTrue();
});
