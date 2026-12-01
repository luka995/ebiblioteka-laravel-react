<?php

use App\Enums\ImportFailureStageEnum;
use App\Enums\ImportRowStatusEnum;
use App\Enums\ImportStatusEnum;
use App\Enums\LibraryRole;
use App\Enums\UserImportFailureEnum;
use App\Jobs\PrepareUserImportJob;
use App\Jobs\ProcessUserImportJob;
use App\Models\Library;
use App\Models\SchoolYear;
use App\Models\User;
use App\Models\UserImport;
use App\Models\UserImportRow;
use App\Services\ActiveLibraryService;
use App\Services\GlobalSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

function userImportApiHeaders(): array
{
    return ['Accept' => 'application/json'];
}

function userImportApiAdmin(Library $library): User
{
    $user = User::factory()->create();
    $user->libraries()->attach($library->id, ['role' => LibraryRole::LibraryAdmin->value]);

    return $user;
}

function userImportApiYear(int $year = 2026): SchoolYear
{
    return SchoolYear::factory()->forYear($year)->create();
}

function userImportApiActivate(User $actor, Library $library): void
{
    app(ActiveLibraryService::class)->set($actor, $library->id);
}

function userImportApiRecord(Library $library, User $actor, SchoolYear $year, array $attributes = []): UserImport
{
    return UserImport::create([
        'library_id' => $library->id,
        'school_year_id' => $year->id,
        'user_id' => $actor->id,
        'original_filename' => 'users.xlsx',
        'file_path' => 'users.xlsx',
        'file_size' => 100,
        'status' => ImportStatusEnum::Ready,
        ...$attributes,
    ]);
}

function userImportApiRow(UserImport $import, array $attributes = []): UserImportRow
{
    return $import->rows()->create([
        'row_number' => 15 + $import->rows()->count(),
        'input_version' => 1,
        'raw_payload' => [
            'first_name' => 'Ana',
            'last_name' => 'Anić',
            'username' => 'ana.anic',
            'email' => 'ana@example.com',
        ],
        ...$attributes,
    ]);
}

function userImportApiXlsx(array $rows, string $name = 'users.xlsx'): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'user-import-api-');
    test()->beforeApplicationDestroyed(fn () => unlink($path));
    $writer = new Writer;
    $writer->openToFile($path);
    $writer->getCurrentSheet()->setName('Users');

    foreach ($rows as $values) {
        $writer->addRow(Row::fromValues($values));
    }

    $writer->close();

    return new UploadedFile($path, $name, null, null, true);
}

beforeEach(function (): void {
    app()->setLocale('sr-Latn');
    Storage::fake('user-imports');
    Queue::fake();
});

test('upload stores the file with the authenticated actor and school year snapshot', function () {
    $library = Library::factory()->create();
    $year = userImportApiYear();
    $admin = userImportApiAdmin($library);
    userImportApiActivate($admin, $library);
    app(GlobalSettings::class)->set(GlobalSettings::ACTIVE_SCHOOL_YEAR_ID, $year->id);

    $response = $this->actingAs($admin)->postJson('/api/v1/user-imports', [
        'file' => userImportApiXlsx([
            ['Ime', 'Prezime', 'Korisničko ime', 'Email'],
            ['Ana', 'Anić', 'ana.anic', 'ana@example.com'],
        ]),
    ], userImportApiHeaders());

    $response->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.requested_by', $admin->displayName())
        ->assertJsonPath('data.school_year_name', $year->name)
        ->assertJsonPath('data.total_rows', 0);

    $import = UserImport::where('library_id', $library->id)->sole();

    expect($import->user_id)->toBe($admin->id)
        ->and($import->school_year_id)->toBe($year->id)
        ->and($import->status)->toBe(ImportStatusEnum::Pending);

    Storage::disk('user-imports')->assertExists($import->file_path);
    Queue::assertPushed(PrepareUserImportJob::class, fn (PrepareUserImportJob $job): bool => $job->userImportId === $import->id);
});

test('librarians cannot view or create user imports and libraries are scoped', function () {
    $library = Library::factory()->create();
    $otherLibrary = Library::factory()->create();
    $year = userImportApiYear();
    $librarian = User::factory()->libraryRole($library, LibraryRole::Librarian)->create();
    $admin = userImportApiAdmin($library);
    userImportApiActivate($admin, $library);
    $import = userImportApiRecord($library, $admin, $year);

    $this->actingAs($librarian)->getJson('/api/v1/user-imports', userImportApiHeaders())->assertForbidden();
    $this->actingAs($librarian)->postJson('/api/v1/user-imports', [], userImportApiHeaders())->assertForbidden();

    $foreignAdmin = userImportApiAdmin($otherLibrary);
    userImportApiActivate($foreignAdmin, $otherLibrary);

    $this->actingAs($foreignAdmin)
        ->getJson("/api/v1/user-imports/{$import->id}", userImportApiHeaders())
        ->assertForbidden();
});

test('user import index validates common sorting and pagination parameters', function () {
    $library = Library::factory()->create();
    $admin = userImportApiAdmin($library);
    userImportApiActivate($admin, $library);

    $this->actingAs($admin)
        ->getJson('/api/v1/user-imports?per_page=50&sort=created_at&direction=desc')
        ->assertOk()
        ->assertJsonPath('meta.per_page', 50);

    $this->getJson('/api/v1/user-imports?page=0')->assertUnprocessable();
    $this->getJson('/api/v1/user-imports?direction[]=desc')->assertUnprocessable();
});

test('rows endpoint filters searches and reports matching counts', function () {
    $library = Library::factory()->create();
    $year = userImportApiYear();
    $admin = userImportApiAdmin($library);
    userImportApiActivate($admin, $library);
    $import = userImportApiRecord($library, $admin, $year);
    userImportApiRow($import, [
        'first_name' => 'Ana',
        'last_name' => 'Anić',
        'username' => 'ana.anic',
    ]);
    userImportApiRow($import, [
        'first_name' => 'Marko',
        'last_name' => 'Marković',
        'username' => 'marko.markovic',
        'status' => ImportRowStatusEnum::Failed,
        'failure_stage' => ImportFailureStageEnum::Preparation,
        'failure_code' => UserImportFailureEnum::DuplicateUsername,
    ]);

    $this->actingAs($admin)
        ->getJson("/api/v1/user-imports/{$import->id}/rows?search=Anić&per_page=10", userImportApiHeaders())
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.username', 'ana.anic')
        ->assertJsonPath('meta.matching_pending_rows', 1)
        ->assertJsonPath('meta.matching_failed_rows', 0);

    $this->actingAs($admin)
        ->getJson("/api/v1/user-imports/{$import->id}/rows?status=failed&failure_code=duplicate_username", userImportApiHeaders())
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.failure_code', 'duplicate_username');

    $this->getJson("/api/v1/user-imports/{$import->id}/rows?status=unknown", userImportApiHeaders())
        ->assertUnprocessable();
    $this->getJson("/api/v1/user-imports/{$import->id}/rows?search[]=Ana", userImportApiHeaders())
        ->assertUnprocessable();
});

test('start queues processing for selected pending rows', function () {
    $library = Library::factory()->create();
    $year = userImportApiYear();
    $admin = userImportApiAdmin($library);
    userImportApiActivate($admin, $library);
    $import = userImportApiRecord($library, $admin, $year);
    $pending = userImportApiRow($import);

    $this->actingAs($admin)
        ->postJson("/api/v1/user-imports/{$import->id}/start", [
            'row_ids' => [$pending->id],
        ], userImportApiHeaders())
        ->assertStatus(202)
        ->assertJsonPath('data.selected_rows', 1);

    expect($import->fresh()->status)->toBe(ImportStatusEnum::Processing)
        ->and($pending->fresh()->processing_requested_at)->not->toBeNull();
    Queue::assertPushed(ProcessUserImportJob::class, fn (ProcessUserImportJob $job): bool => $job->userImportId === $import->id);
});

test('retry and edit work on a completed import with failed rows', function () {
    $library = Library::factory()->create();
    $year = userImportApiYear();
    $admin = userImportApiAdmin($library);
    userImportApiActivate($admin, $library);
    $import = userImportApiRecord($library, $admin, $year, ['status' => ImportStatusEnum::CompletedWithErrors]);
    $failed = userImportApiRow($import, [
        'username' => 'marko.markovic',
        'status' => ImportRowStatusEnum::Failed,
        'failure_stage' => ImportFailureStageEnum::Preparation,
        'failure_code' => UserImportFailureEnum::DuplicateUsername,
    ]);

    $this->actingAs($admin)
        ->patchJson("/api/v1/user-imports/{$import->id}/rows/{$failed->id}", [
            'input_version' => $failed->input_version,
            'changes' => ['username' => 'marko.izmenjen'],
        ], userImportApiHeaders())
        ->assertOk()
        ->assertJsonPath('data.username', 'marko.izmenjen')
        ->assertJsonPath('data.input_version', $failed->input_version + 1);

    $this->actingAs($admin)
        ->postJson("/api/v1/user-imports/{$import->id}/retry", [
            'row_ids' => [$failed->id],
        ], userImportApiHeaders())
        ->assertStatus(202)
        ->assertJsonPath('data.selected_rows', 1);

    expect($failed->fresh()->status)->toBe(ImportRowStatusEnum::Pending)
        ->and($import->fresh()->status)->toBe(ImportStatusEnum::Processing);
});

test('all_matching start selects every pending row matching the filters', function () {
    $library = Library::factory()->create();
    $year = userImportApiYear();
    $admin = userImportApiAdmin($library);
    userImportApiActivate($admin, $library);
    $import = userImportApiRecord($library, $admin, $year);
    $first = userImportApiRow($import);
    $second = userImportApiRow($import, ['username' => 'drugi.user']);

    $this->actingAs($admin)
        ->postJson("/api/v1/user-imports/{$import->id}/start", [
            'all_matching' => true,
            'filters' => ['status' => 'pending'],
        ], userImportApiHeaders())
        ->assertStatus(202)
        ->assertJsonPath('data.selected_rows', 2);

    expect($first->fresh()->processing_requested_at)->not->toBeNull()
        ->and($second->fresh()->processing_requested_at)->not->toBeNull();
});

test('retry all_matching selects failed rows', function () {
    $library = Library::factory()->create();
    $year = userImportApiYear();
    $admin = userImportApiAdmin($library);
    userImportApiActivate($admin, $library);
    $import = userImportApiRecord($library, $admin, $year, ['status' => ImportStatusEnum::CompletedWithErrors]);
    $first = userImportApiRow($import, [
        'status' => ImportRowStatusEnum::Failed,
        'failure_stage' => ImportFailureStageEnum::Preparation,
        'failure_code' => UserImportFailureEnum::DuplicateUsername,
    ]);
    $second = userImportApiRow($import, [
        'username' => 'drugi.user',
        'status' => ImportRowStatusEnum::Failed,
        'failure_stage' => ImportFailureStageEnum::Preparation,
        'failure_code' => UserImportFailureEnum::DuplicateEmail,
    ]);

    $this->actingAs($admin)
        ->postJson("/api/v1/user-imports/{$import->id}/retry", [
            'all_matching' => true,
            'filters' => ['status' => 'failed'],
        ], userImportApiHeaders())
        ->assertStatus(202)
        ->assertJsonPath('data.selected_rows', 2);

    expect($first->fresh()->status)->toBe(ImportRowStatusEnum::Pending)
        ->and($second->fresh()->status)->toBe(ImportRowStatusEnum::Pending);
});

test('preparation can be retried from the API', function () {
    $library = Library::factory()->create();
    $year = userImportApiYear();
    $admin = userImportApiAdmin($library);
    userImportApiActivate($admin, $library);
    $import = userImportApiRecord($library, $admin, $year, ['status' => ImportStatusEnum::Pending]);
    $row = userImportApiRow($import);

    $this->actingAs($admin)
        ->postJson("/api/v1/user-imports/{$import->id}/retry-preparation", [], userImportApiHeaders())
        ->assertOk()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.preparation_state', 'queued');

    expect($import->rows()->count())->toBe(0)
        ->and($row->fresh())->toBeNull();
    Queue::assertPushed(PrepareUserImportJob::class, fn (PrepareUserImportJob $job): bool => $job->userImportId === $import->id);
});

test('cancel and delete respect imported rows and remove the file', function () {
    $library = Library::factory()->create();
    $year = userImportApiYear();
    $admin = userImportApiAdmin($library);
    userImportApiActivate($admin, $library);
    $import = userImportApiRecord($library, $admin, $year);
    Storage::disk('user-imports')->put($import->file_path, 'file');

    $this->actingAs($admin)
        ->postJson("/api/v1/user-imports/{$import->id}/cancel", [], userImportApiHeaders())
        ->assertOk()
        ->assertJsonPath('data.status', 'cancelled');

    $this->actingAs($admin)
        ->deleteJson("/api/v1/user-imports/{$import->id}", [], userImportApiHeaders())
        ->assertNoContent();

    Storage::disk('user-imports')->assertMissing($import->file_path);
    expect(UserImport::find($import->id))->toBeNull();
});
