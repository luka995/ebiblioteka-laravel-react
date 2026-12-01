<?php

use App\Enums\ImportFailureStageEnum;
use App\Enums\ImportRowStatusEnum;
use App\Enums\ImportStatusEnum;
use App\Enums\LibraryRole;
use App\Enums\UserImportFailureEnum;
use App\Jobs\ProcessUserImportJob;
use App\Models\ClassEnrollment;
use App\Models\ClassroomHistory;
use App\Models\Library;
use App\Models\SchoolClass;
use App\Models\SchoolYear;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserImport;
use App\Models\UserImportRow;
use App\Services\UserImports\UserImportClassResolver;
use App\Services\UserImports\UserImportRetryService;
use App\Services\UserImports\UserImportRowEditService;
use App\Services\UserImports\UserImportStartService;
use App\Support\BarCode;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;

function userProcessingImport(?Library $library = null, ?SchoolYear $schoolYear = null): UserImport
{
    return UserImport::create([
        'library_id' => ($library ?? Library::factory()->create())->id,
        'school_year_id' => ($schoolYear ?? SchoolYear::factory()->create())->id,
        'user_id' => User::factory()->create()->id,
        'original_filename' => 'users.xlsx',
        'file_path' => 'users.xlsx',
        'file_size' => 100,
        'status' => ImportStatusEnum::Ready,
    ]);
}

function userProcessingRow(UserImport $import, array $payload = [], array $attributes = []): UserImportRow
{
    $payload = array_replace([
        'first_name' => 'Ana',
        'last_name' => 'Anić',
        'username' => 'ana.anic',
        'email' => 'ana.anic@example.com',
        'jmbg' => '0101990123456',
        'address' => 'Ulica 1',
        'city' => 'Beograd',
        'post_code' => '11000',
        'class' => '5-1',
        'tags' => ['Lektira'],
    ], $payload);

    return $import->rows()->create([
        'row_number' => 15 + $import->rows()->count(),
        'raw_payload' => $payload,
        'first_name' => $payload['first_name'],
        'last_name' => $payload['last_name'],
        'username' => $payload['username'],
        'email' => $payload['email'],
        'jmbg' => $payload['jmbg'],
        'class_name' => $payload['class'],
        'tags' => $payload['tags'],
        ...$attributes,
    ]);
}

function processUserRows(UserImport $import, array $rows): void
{
    app(UserImportStartService::class)->start($import, array_map(fn (UserImportRow $row): int => $row->id, $rows));
    app()->call([new ProcessUserImportJob($import->id), 'handle']);
}

beforeEach(function (): void {
    Queue::fake();
});

test('failed callback marks selected user import rows as job failures', function () {
    $import = userProcessingImport();
    $row = userProcessingRow($import);
    app(UserImportStartService::class)->start($import, [$row->id]);

    (new ProcessUserImportJob($import->id))->failed(new RuntimeException('worker failed'));

    expect($import->fresh()->status)->toBe(ImportStatusEnum::Failed)
        ->and($import->fresh()->failure_code)->toBe(UserImportFailureEnum::JobFailed)
        ->and($row->fresh()->status)->toBe(ImportRowStatusEnum::Failed)
        ->and($row->fresh()->failure_stage)->toBe(ImportFailureStageEnum::Processing)
        ->and($row->fresh()->failure_code)->toBe(UserImportFailureEnum::JobFailed);
});

test('processing creates a user with membership, barcode, class and tags', function () {
    $library = Library::factory()->create();
    $schoolYear = SchoolYear::factory()->create();
    $import = userProcessingImport($library, $schoolYear);
    $row = userProcessingRow($import);

    processUserRows($import, [$row]);

    $row->refresh();
    $import->refresh();
    $user = $row->user;
    $membership = $user?->libraries()->whereKey($library->id)->first();

    expect($row->status)->toBe(ImportRowStatusEnum::Imported)
        ->and($import->status)->toBe(ImportStatusEnum::Completed)
        ->and($import->imported_rows)->toBe(1)
        ->and($import->failed_rows)->toBe(0)
        ->and($user)->not->toBeNull()
        ->and($user->username)->toBe('ana.anic')
        ->and($user->email)->toBe('ana.anic@example.com')
        ->and($user->bar_code)->not->toBeNull()
        ->and(BarCode::validate($user->bar_code))->toBeTrue()
        ->and($row->bar_code)->toBe($user->bar_code)
        ->and($membership?->pivot?->role)->toBe(LibraryRole::User)
        ->and($row->class_id)->not->toBeNull()
        ->and($row->schoolClass?->name)->toBe('5-1')
        ->and($row->schoolClass?->grade->value)->toBe(5)
        ->and($user->tags()->pluck('name')->all())->toBe(['Lektira'])
        ->and($row->resolved_payload['created'])->toBeTrue()
        ->and($row->resolved_payload['membership'])->toBe('created')
        ->and($row->field_sources['user'])->toBe('created')
        ->and($row->field_sources['bar_code'])->toBe('generated')
        ->and($row->field_sources['membership'])->toBe('created');

    $enrollment = ClassEnrollment::where('user_id', $user->id)->where('class_id', $row->class_id)->first();
    $history = ClassroomHistory::where('user_id', $user->id)->where('class_id', $row->class_id)->first();

    expect($enrollment?->assigned_by_id)->toBe($import->user_id)
        ->and($history?->changed_by_id)->toBe($import->user_id);
});

test('new users can be imported without email', function () {
    $library = Library::factory()->create();
    $schoolYear = SchoolYear::factory()->create();
    $import = userProcessingImport($library, $schoolYear);
    $row = userProcessingRow($import, [
        'username' => 'bez.email',
        'email' => null,
        'jmbg' => null,
        'class' => null,
        'tags' => [],
    ]);

    processUserRows($import, [$row]);

    $row->refresh();

    expect($row->status)->toBe(ImportRowStatusEnum::Imported)
        ->and($row->user)->not->toBeNull()
        ->and($row->user->email)->toBeNull()
        ->and($row->user->username)->toBe('bez.email')
        ->and($row->user->libraries()->whereKey($library->id)->exists())->toBeTrue()
        ->and($row->class_id)->toBeNull()
        ->and($row->resolved_payload['email'])->toBeNull();
});

test('an existing account from another library is linked without overwriting its data', function () {
    $activeLibrary = Library::factory()->create();
    $otherLibrary = Library::factory()->create();
    $schoolYear = SchoolYear::factory()->create();
    $existing = User::factory()->create([
        'first_name' => 'Postojeća',
        'last_name' => 'Osoba',
        'username' => 'postojeca.osoba',
        'email' => 'postojeca@example.com',
        'jmbg' => '0101990123456',
        'bar_code' => '0000000001236',
    ]);
    $existing->libraries()->attach($otherLibrary->id, ['role' => LibraryRole::User->value]);

    $import = userProcessingImport($activeLibrary, $schoolYear);
    $row = userProcessingRow($import, [
        'first_name' => 'Novo',
        'last_name' => 'Ime',
        'username' => 'postojeca.osoba',
        'email' => 'postojeca@example.com',
        'class' => '5-1',
        'tags' => ['Novi tag'],
    ]);

    processUserRows($import, [$row]);

    $row->refresh();
    $existing->refresh();
    $membership = $existing->libraries()->whereKey($activeLibrary->id)->first();

    expect(User::where('username', 'postojeca.osoba')->count())->toBe(1)
        ->and($existing->first_name)->toBe('Postojeća')
        ->and($existing->last_name)->toBe('Osoba')
        ->and($existing->email)->toBe('postojeca@example.com')
        ->and($existing->bar_code)->toBe('0000000001236')
        ->and($existing->libraries()->whereKey($otherLibrary->id)->exists())->toBeTrue()
        ->and($membership?->pivot?->role)->toBe(LibraryRole::User)
        ->and($row->status)->toBe(ImportRowStatusEnum::Imported)
        ->and($row->user_id)->toBe($existing->id)
        ->and($row->bar_code)->toBe('0000000001236')
        ->and($row->class_id)->not->toBeNull()
        ->and($existing->tags()->where('tags.library_id', $activeLibrary->id)->pluck('name')->all())->toBe(['Novi tag'])
        ->and($row->resolved_payload['created'])->toBeFalse()
        ->and($row->resolved_payload['membership'])->toBe('created');
});

test('an existing active member keeps the role and receives class and tags', function () {
    $library = Library::factory()->create();
    $schoolYear = SchoolYear::factory()->create();
    $existing = User::factory()->create([
        'username' => 'aktivni.clan',
        'email' => 'aktivni@example.com',
        'jmbg' => '0101990123456',
    ]);
    $existing->libraries()->attach($library->id, ['role' => LibraryRole::Librarian->value]);

    $import = userProcessingImport($library, $schoolYear);
    $row = userProcessingRow($import, [
        'username' => 'aktivni.clan',
        'email' => 'aktivni@example.com',
        'class' => 'V-2',
        'tags' => ['Matura'],
    ]);

    processUserRows($import, [$row]);

    $row->refresh();
    $membership = $existing->libraries()->whereKey($library->id)->first();

    expect($existing->libraries()->whereKey($library->id)->count())->toBe(1)
        ->and($membership?->pivot?->role)->toBe(LibraryRole::Librarian)
        ->and($row->status)->toBe(ImportRowStatusEnum::Imported)
        ->and($row->class_id)->not->toBeNull()
        ->and($row->schoolClass?->name)->toBe('V-2')
        ->and($row->schoolClass?->grade->value)->toBe(5)
        ->and($existing->tags()->where('tags.library_id', $library->id)->pluck('name')->all())->toBe(['Matura'])
        ->and($row->resolved_payload['membership'])->toBe('existing');
});

test('a soft deleted membership is restored with the user role', function () {
    $library = Library::factory()->create();
    $schoolYear = SchoolYear::factory()->create();
    $existing = User::factory()->create([
        'username' => 'obrisani.clan',
        'email' => 'obrisani@example.com',
        'jmbg' => '0101990123456',
    ]);
    $existing->libraries()->attach($library->id, ['role' => LibraryRole::User->value]);
    $existing->librariesWithTrashed()->whereKey($library->id)->firstOrFail()->pivot->delete();

    $import = userProcessingImport($library, $schoolYear);
    $row = userProcessingRow($import, [
        'username' => 'obrisani.clan',
        'email' => 'obrisani@example.com',
        'class' => 'VIII3',
        'tags' => ['Povratnik'],
    ]);

    processUserRows($import, [$row]);

    $membership = $existing->librariesWithTrashed()->whereKey($library->id)->first();

    expect($membership)->not->toBeNull()
        ->and($membership->pivot->deleted_at)->toBeNull()
        ->and($membership->pivot->role)->toBe(LibraryRole::User)
        ->and($row->fresh()->status)->toBe(ImportRowStatusEnum::Imported)
        ->and($row->fresh()->resolved_payload['membership'])->toBe('restored');
});

test('identity conflicts and ambiguous identities fail without creating users', function () {
    $library = Library::factory()->create();
    $schoolYear = SchoolYear::factory()->create();
    $emailOwner = User::factory()->create([
        'username' => 'email.owner',
        'email' => 'email.owner@example.com',
        'jmbg' => null,
    ]);
    $usernameOwner = User::factory()->create([
        'username' => 'username.owner',
        'email' => 'username.owner@example.com',
        'jmbg' => null,
    ]);
    $import = userProcessingImport($library, $schoolYear);
    $conflict = userProcessingRow($import, [
        'username' => 'username.owner',
        'email' => 'email.owner@example.com',
        'jmbg' => null,
    ]);

    processUserRows($import, [$conflict]);

    expect($conflict->fresh()->status)->toBe(ImportRowStatusEnum::Failed)
        ->and($conflict->fresh()->failure_code)->toBe(UserImportFailureEnum::IdentityConflict)
        ->and(User::where('username', 'username.owner')->count())->toBe(1)
        ->and(User::where('username', 'email.owner')->count())->toBe(1)
        ->and($emailOwner->fresh()->libraries()->whereKey($library->id)->exists())->toBeFalse()
        ->and($usernameOwner->fresh()->libraries()->whereKey($library->id)->exists())->toBeFalse();

    User::factory()->create(['jmbg' => '1111111111111']);
    User::factory()->create(['jmbg' => '1111111111111']);
    $ambiguousImport = userProcessingImport($library, $schoolYear);
    $ambiguous = userProcessingRow($ambiguousImport, [
        'username' => 'nova.osoba',
        'email' => null,
        'jmbg' => '1111111111111',
    ]);

    processUserRows($ambiguousImport, [$ambiguous]);

    expect($ambiguous->fresh()->status)->toBe(ImportRowStatusEnum::Failed)
        ->and($ambiguous->fresh()->failure_code)->toBe(UserImportFailureEnum::AmbiguousIdentity);
});

test('a globally deleted account cannot be linked', function () {
    $library = Library::factory()->create();
    $schoolYear = SchoolYear::factory()->create();
    $deleted = User::factory()->create([
        'username' => 'deaktiviran',
        'email' => 'deaktiviran@example.com',
        'jmbg' => null,
    ]);
    $deleted->delete();

    $import = userProcessingImport($library, $schoolYear);
    $row = userProcessingRow($import, [
        'username' => 'deaktiviran',
        'email' => 'deaktiviran@example.com',
        'jmbg' => null,
    ]);

    processUserRows($import, [$row]);

    expect($row->fresh()->status)->toBe(ImportRowStatusEnum::Failed)
        ->and($row->fresh()->failure_code)->toBe(UserImportFailureEnum::AccountInactive)
        ->and(User::withTrashed()->where('username', 'deaktiviran')->count())->toBe(1);
});

test('class creation failure rolls back the newly created user', function () {
    $library = Library::factory()->create();
    $schoolYear = SchoolYear::factory()->create();
    $import = userProcessingImport($library, $schoolYear);
    $row = userProcessingRow($import, [
        'username' => 'rollback.user',
        'class' => 'A',
    ]);

    processUserRows($import, [$row]);

    expect($row->fresh()->status)->toBe(ImportRowStatusEnum::Failed)
        ->and($row->fresh()->failure_code)->toBe(UserImportFailureEnum::InvalidClassGrade)
        ->and(User::where('username', 'rollback.user')->exists())->toBeFalse();
});

test('tags are matched case insensitively and classes are reused', function () {
    $library = Library::factory()->create();
    $schoolYear = SchoolYear::factory()->create();
    $existingTag = Tag::create([
        'library_id' => $library->id,
        'name' => 'Lektira',
    ]);
    $import = userProcessingImport($library, $schoolYear);
    $first = userProcessingRow($import, [
        'username' => 'prvi.ucenik',
        'class' => '5-1',
        'tags' => ['lektira', 'LEKTIRA', 'Domaća'],
    ]);
    $second = userProcessingRow($import, [
        'username' => 'drugi.ucenik',
        'email' => 'drugi@example.com',
        'jmbg' => '0101990123457',
        'class' => '5-1',
        'tags' => ['Lektira'],
    ]);

    processUserRows($import, [$first, $second]);

    expect(Tag::where('library_id', $library->id)->whereRaw('lower(name) = ?', ['lektira'])->count())->toBe(1)
        ->and(Tag::where('library_id', $library->id)->whereRaw('lower(name) = ?', ['domaća'])->count())->toBe(1)
        ->and($first->fresh()->status)->toBe(ImportRowStatusEnum::Imported)
        ->and($second->fresh()->status)->toBe(ImportRowStatusEnum::Imported)
        ->and($first->fresh()->class_id)->toBe($second->fresh()->class_id)
        ->and(SchoolClass::where('library_id', $library->id)->where('school_year_id', $schoolYear->id)->count())->toBe(1)
        ->and($first->fresh()->user->tags()->where('tags.library_id', $library->id)->pluck('name')->sort()->values()->all())
        ->toBe(['Domaća', 'Lektira'])
        ->and($existingTag->fresh()->name)->toBe('Lektira');
});

test('class grade parser handles common class names', function () {
    $resolver = app(UserImportClassResolver::class);

    expect($resolver->gradeFromName('5-1')?->value)->toBe(5)
        ->and($resolver->gradeFromName('V-2')?->value)->toBe(5)
        ->and($resolver->gradeFromName('VIII3')?->value)->toBe(8)
        ->and($resolver->gradeFromName('1/4')?->value)->toBe(1)
        ->and($resolver->gradeFromName('A')?->value)->toBeNull();
});

test('retry resets a failed row and edit updates preview values', function () {
    $library = Library::factory()->create();
    $schoolYear = SchoolYear::factory()->create();
    $import = userProcessingImport($library, $schoolYear);
    $row = userProcessingRow($import, [], [
        'status' => ImportRowStatusEnum::Failed,
        'failure_stage' => ImportFailureStageEnum::Processing,
        'failure_code' => UserImportFailureEnum::ClassInactive,
        'failure_message' => 'Test failure',
        'user_id' => User::factory()->create()->id,
        'class_id' => SchoolClass::factory()->for($library)->for($schoolYear)->create()->id,
        'bar_code' => '0000000001236',
    ]);
    userProcessingRow($import, [
        'username' => 'drugi.user',
        'email' => 'drugi@example.com',
        'jmbg' => '0101990123457',
    ]);
    $import->update(['status' => ImportStatusEnum::CompletedWithErrors, 'failed_rows' => 1]);

    $row->refresh();

    $edited = app(UserImportRowEditService::class)->update($import, $row->id, $row->input_version, [
        'username' => 'izmenjen.user',
        'class' => 'V-2',
        'tags' => ['Nova', 'Lektira'],
    ]);

    expect($edited->username)->toBe('izmenjen.user')
        ->and($edited->class_name)->toBe('V-2')
        ->and($edited->tags)->toBe(['Nova', 'Lektira'])
        ->and($edited->input_version)->toBe(2)
        ->and($edited->input_overrides['username'])->toBe('izmenjen.user');

    expect(fn () => app(UserImportRowEditService::class)->update($import, $row->id, $edited->input_version, [
        'username' => 'drugi.user',
    ]))->toThrow(ValidationException::class);

    app(UserImportRetryService::class)->retry($import, [$row->id]);

    $row->refresh();
    $import->refresh();

    expect($row->status)->toBe(ImportRowStatusEnum::Pending)
        ->and($row->failure_code)->toBeNull()
        ->and($row->user_id)->toBeNull()
        ->and($row->class_id)->toBeNull()
        ->and($row->bar_code)->toBeNull()
        ->and($import->status)->toBe(ImportStatusEnum::Processing);
});
