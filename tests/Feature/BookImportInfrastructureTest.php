<?php

use App\Enums\BookImportFailureEnum;
use App\Enums\BookImportModeEnum;
use App\Enums\ImportFailureStageEnum;
use App\Enums\ImportRowStatusEnum;
use App\Enums\ImportStatusEnum;
use App\Enums\IsbnLookupStatusEnum;
use App\Enums\LibraryRole;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookImport;
use App\Models\Library;
use App\Models\User;
use App\Services\AuthorizationService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

function bookImportRecord(Library $library, array $attributes = []): BookImport
{
    return BookImport::create(array_merge([
        'library_id' => $library->id,
        'original_filename' => 'books.xlsx',
        'file_path' => 'uploads/books.xlsx',
        'file_size' => 1024,
    ], $attributes));
}

test('import enum options use labels from the selected locale', function (string $locale) {
    app()->setLocale($locale);
    $translations = require lang_path($locale.'/book_imports.php');
    $importTranslations = require lang_path($locale.'/imports.php');

    foreach ([
        ImportStatusEnum::class => [$importTranslations, 'status'],
        ImportRowStatusEnum::class => [$importTranslations, 'row_status'],
        ImportFailureStageEnum::class => [$importTranslations, 'failure_stages'],
        BookImportModeEnum::class => [$translations, 'modes'],
        BookImportFailureEnum::class => [$translations, 'failures'],
        IsbnLookupStatusEnum::class => [$translations, 'lookup_status'],
    ] as $enum => [$enumTranslations, $group]) {
        $expected = [];

        foreach ($enum::cases() as $case) {
            $expected[$case->value] = $enumTranslations[$group][$case->value];
        }

        expect($enum::toArrayWithValue())->toBe($expected);
    }
})->with(['en', 'sr-Latn', 'sr-Cyrl']);

test('database rejects a second active import for the same library', function (
    ImportStatusEnum $first,
    ImportStatusEnum $second,
) {
    $library = Library::factory()->create();
    bookImportRecord($library, ['status' => $first]);

    expect(fn () => bookImportRecord($library, ['status' => $second]))
        ->toThrow(QueryException::class, 'book_imports_one_active_per_library');
})->with([
    [ImportStatusEnum::Pending, ImportStatusEnum::Pending],
    [ImportStatusEnum::Pending, ImportStatusEnum::Ready],
    [ImportStatusEnum::Pending, ImportStatusEnum::Processing],
    [ImportStatusEnum::Ready, ImportStatusEnum::Pending],
    [ImportStatusEnum::Ready, ImportStatusEnum::Ready],
    [ImportStatusEnum::Ready, ImportStatusEnum::Processing],
    [ImportStatusEnum::Processing, ImportStatusEnum::Pending],
    [ImportStatusEnum::Processing, ImportStatusEnum::Ready],
    [ImportStatusEnum::Processing, ImportStatusEnum::Processing],
]);

test('finished imports do not block new imports or imports in other libraries', function (
    ImportStatusEnum $status,
) {
    $library = Library::factory()->create();
    bookImportRecord($library, ['status' => $status]);
    bookImportRecord($library, ['status' => $status]);
    $active = bookImportRecord($library);
    $other = bookImportRecord(Library::factory()->create());

    expect($active->fresh()->status)->toBe(ImportStatusEnum::Pending)
        ->and($other->fresh()->status)->toBe(ImportStatusEnum::Pending);
})->with([
    ImportStatusEnum::Completed,
    ImportStatusEnum::CompletedWithErrors,
    ImportStatusEnum::Failed,
]);

test('database also prevents reactivating an old import while another is active', function () {
    $library = Library::factory()->create();
    $old = bookImportRecord($library, ['status' => ImportStatusEnum::CompletedWithErrors]);
    bookImportRecord($library, ['status' => ImportStatusEnum::Ready]);

    expect(fn () => $old->update(['status' => ImportStatusEnum::Processing]))
        ->toThrow(QueryException::class, 'book_imports_one_active_per_library');
});

test('row numbers are unique within an import but can repeat across imports', function () {
    $first = bookImportRecord(Library::factory()->create());
    $second = bookImportRecord(Library::factory()->create());
    $data = ['row_number' => 15, 'raw_payload' => ['title' => 'Naslov']];
    $first->rows()->create($data);
    $second->rows()->create($data);

    expect(fn () => $first->rows()->create($data))
        ->toThrow(QueryException::class, 'book_import_rows_book_import_id_row_number_unique');
});

test('import history preserves original input and diagnostics when related records are deleted', function () {
    $library = Library::factory()->create();
    $user = User::factory()->create();
    $book = Book::factory()->for($library)->create();
    $copy = BookCopy::factory()->for($library)->for($book)->create();
    $original = ['title' => 'Original', 'inventory_number' => '00123'];
    $import = bookImportRecord($library, [
        'user_id' => $user->id,
        'status' => ImportStatusEnum::CompletedWithErrors,
        'headers' => ['Naslov', 'Inventarni broj'],
        'column_map' => ['title' => 0, 'inventory_number' => 1],
        'processed_rows' => 1,
        'failed_rows' => 1,
        'completed_attempts' => 2,
    ]);
    $row = $import->rows()->create([
        'row_number' => 15,
        'raw_payload' => $original,
        'input_overrides' => ['title' => 'Ispravka', 'inventory_number' => null],
        'input_version' => 2,
        'status' => ImportRowStatusEnum::Failed,
        'failure_code' => BookImportFailureEnum::LookupFailed,
        'attempt_mode' => BookImportModeEnum::IsbnCheck,
        'attempts' => 3,
        'completed_attempts' => 2,
        'lookup_diagnostics' => ['source' => 'cobiss', 'status' => 'failed', 'reason' => 'timeout'],
        'book_id' => $book->id,
        'book_copy_id' => $copy->id,
        'processing_requested_at' => now(),
    ]);

    expect($row->bookImport->is($import))->toBeTrue()
        ->and($row->book->is($book))->toBeTrue()
        ->and($row->bookCopy->is($copy))->toBeTrue()
        ->and($import->library->is($library))->toBeTrue()
        ->and($import->user->is($user))->toBeTrue();

    DB::table('book_copies')->where('id', $copy->id)->delete();
    DB::table('books')->where('id', $book->id)->delete();
    DB::table('users')->where('id', $user->id)->delete();

    $row->refresh();
    $import->refresh();

    expect($row->book_id)->toBeNull()
        ->and($row->book_copy_id)->toBeNull()
        ->and($import->user_id)->toBeNull()
        ->and($row->raw_payload)->toBe($original)
        ->and($row->input_overrides)->toBe(['title' => 'Ispravka', 'inventory_number' => null])
        ->and($row->failure_code)->toBe(BookImportFailureEnum::LookupFailed)
        ->and($row->lookup_diagnostics['reason'])->toBe('timeout')
        ->and($row->attempt_mode)->toBe(BookImportModeEnum::IsbnCheck)
        ->and($row->attempts)->toBe(3)
        ->and($row->completed_attempts)->toBe(2)
        ->and($import->processed_rows)->toBe(1)
        ->and($import->completed_attempts)->toBe(2);
});

test('deleting a library cascades its imports and staged rows', function () {
    $library = Library::factory()->create();
    $import = bookImportRecord($library);
    $row = $import->rows()->create(['row_number' => 15, 'raw_payload' => []]);

    DB::table('libraries')->where('id', $library->id)->delete();

    $this->assertModelMissing($import);
    $this->assertModelMissing($row);
});

test('library admins can manage imports only in their library', function () {
    $library = Library::factory()->create();
    $actor = User::factory()->create();
    $actor->libraries()->attach($library, ['role' => LibraryRole::LibraryAdmin->value]);
    $own = bookImportRecord($library);
    $foreign = bookImportRecord(Library::factory()->create());
    $gate = Gate::forUser($actor);

    foreach (['view', 'start', 'retry', 'updateRow'] as $action) {
        expect($gate->allows($action, $own))->toBeTrue()
            ->and($gate->allows($action, $foreign))->toBeFalse();
    }

    $this->actingAs($actor)->getJson('/api/v1/auth/me', [
        'Origin' => 'http://localhost:3001',
        'Accept' => 'application/json',
    ])->assertOk()
        ->assertJsonPath('permissions.book_imports.viewAny', true)
        ->assertJsonPath('permissions.book_imports.create', true);
});

test('librarians cannot access any part of the book import flow', function () {
    $library = Library::factory()->create();
    $actor = User::factory()->create();
    $actor->libraries()->attach($library, ['role' => LibraryRole::Librarian->value]);
    $import = bookImportRecord($library, ['status' => ImportStatusEnum::Ready]);
    $row = $import->rows()->create([
        'row_number' => 2,
        'raw_payload' => ['title' => 'Title'],
    ]);
    $gate = Gate::forUser($actor);

    foreach (['viewAny', 'create'] as $action) {
        expect($gate->allows($action, BookImport::class))->toBeFalse();
    }

    foreach (['view', 'start', 'retry', 'updateRow'] as $action) {
        expect($gate->allows($action, $import))->toBeFalse();
    }

    $request = $this->actingAs($actor)->withSession(['active_library_id' => $library->id]);
    $request->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('permissions.book_imports.viewAny', false)
        ->assertJsonPath('permissions.book_imports.create', false);
    $request->getJson('/api/v1/book-imports')->assertForbidden();
    $request->postJson('/api/v1/book-imports')->assertForbidden();
    $request->getJson("/api/v1/book-imports/{$import->id}")->assertForbidden();
    $request->getJson("/api/v1/book-imports/{$import->id}/rows")->assertForbidden();
    $request->postJson("/api/v1/book-imports/{$import->id}/start", [
        'mode' => 'isbn_check',
        'row_ids' => [$row->id],
    ])->assertForbidden();
    $request->postJson("/api/v1/book-imports/{$import->id}/retry", [
        'mode' => 'isbn_check',
        'row_ids' => [$row->id],
    ])->assertForbidden();
    $request->patchJson("/api/v1/book-imports/{$import->id}/rows/{$row->id}", [
        'input_version' => 1,
        'changes' => ['title' => 'Updated title'],
    ])->assertForbidden();
});

test('members and guests cannot access imports', function () {
    $library = Library::factory()->create();
    $member = User::factory()->create();
    $member->libraries()->attach($library, ['role' => LibraryRole::User->value]);
    $import = bookImportRecord($library);

    foreach ([$member, null] as $actor) {
        foreach (['viewAny', 'create'] as $action) {
            expect(Gate::forUser($actor)->allows($action, BookImport::class))->toBeFalse();
        }

        foreach (['view', 'start', 'retry', 'updateRow'] as $action) {
            expect(Gate::forUser($actor)->allows($action, $import))->toBeFalse();
        }
    }

    expect(app(AuthorizationService::class)->globalPermissions($member)['book_imports'])
        ->toBe(['viewAny' => false, 'create' => false]);
});

test('superadmins can manage imports from any library', function () {
    $actor = User::factory()->superAdmin()->create();
    $import = bookImportRecord(Library::factory()->create());
    $gate = Gate::forUser($actor);

    foreach (['viewAny', 'create'] as $action) {
        expect($gate->allows($action, BookImport::class))->toBeTrue();
    }

    foreach (['view', 'start', 'retry', 'updateRow'] as $action) {
        expect($gate->allows($action, $import))->toBeTrue();
    }
});
