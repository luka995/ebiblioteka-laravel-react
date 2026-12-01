<?php

use App\Enums\ImportPreparationStateEnum;
use App\Enums\ImportStatusEnum;
use App\Enums\LibraryRole;
use App\Http\Resources\BookImportResource;
use App\Http\Resources\UserImportResource;
use App\Jobs\PrepareBookImportJob;
use App\Jobs\PrepareUserImportJob;
use App\Models\BookImport;
use App\Models\Library;
use App\Models\SchoolYear;
use App\Models\User;
use App\Models\UserImport;
use App\Services\Imports\ImportPreparationRetryService;
use App\Services\Imports\ImportPreparationStateService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Queue;

function preparationUser(Library $library): User
{
    $user = User::factory()->create();
    $user->libraries()->attach($library->id, ['role' => LibraryRole::LibraryAdmin->value]);

    return $user;
}

function preparationUserImport(Library $library, User $actor, array $attributes = []): UserImport
{
    return UserImport::create([
        'library_id' => $library->id,
        'school_year_id' => SchoolYear::factory()->create()->id,
        'user_id' => $actor->id,
        'original_filename' => 'users.xlsx',
        'file_path' => 'users.xlsx',
        'file_size' => 100,
        'status' => ImportStatusEnum::Pending,
        ...$attributes,
    ]);
}

function preparationBookImport(Library $library, array $attributes = []): BookImport
{
    return BookImport::create([
        'library_id' => $library->id,
        'original_filename' => 'books.xlsx',
        'file_path' => 'books.xlsx',
        'file_size' => 100,
        'status' => ImportStatusEnum::Pending,
        ...$attributes,
    ]);
}

beforeEach(function (): void {
    Queue::fake();
});

test('the shared preparation state service covers both import types', function () {
    $library = Library::factory()->create();
    $actor = preparationUser($library);
    $service = app(ImportPreparationStateService::class);

    $userImport = preparationUserImport($library, $actor);
    $bookImport = preparationBookImport($library);

    expect($service->state($userImport))->toBe(ImportPreparationStateEnum::Queued)
        ->and($service->state($bookImport))->toBe(ImportPreparationStateEnum::Queued);

    foreach ([$userImport, $bookImport] as $import) {
        $import->forceFill([
            'created_at' => now()->subSeconds(40),
            'updated_at' => now()->subSeconds(40),
        ])->save();
        expect($service->state($import->refresh()))->toBe(ImportPreparationStateEnum::QueuedStalled);
    }

    $userImport->forceFill([
        'started_at' => now(),
        'lease_expires_at' => now()->addMinute(),
        'updated_at' => now(),
    ])->save();

    expect($service->state($userImport->refresh()))->toBe(ImportPreparationStateEnum::Preparing);

    $userImport->forceFill([
        'lease_expires_at' => now()->subMinute(),
        'updated_at' => now()->subMinutes(5),
    ])->save();

    expect($service->state($userImport->refresh()))->toBe(ImportPreparationStateEnum::RunningStalled);

    $userImport->update(['status' => ImportStatusEnum::Ready]);
    expect($service->state($userImport->refresh()))->toBe(ImportPreparationStateEnum::Ready);

    $userImport->update(['status' => ImportStatusEnum::Failed]);
    expect($service->state($userImport->refresh()))->toBe(ImportPreparationStateEnum::Failed);
});

test('both import resources expose the same preparation fields', function () {
    $library = Library::factory()->create();
    $actor = preparationUser($library);
    $userImport = preparationUserImport($library, $actor);
    $bookImport = preparationBookImport($library);

    $request = Request::create('/');
    $request->setUserResolver(fn (): User => $actor);

    $userData = (new UserImportResource($userImport))->resolve($request);
    $bookData = (new BookImportResource($bookImport))->resolve($request);

    foreach ([$userData, $bookData] as $data) {
        expect($data['preparation_state'])->toBe('queued')
            ->and($data['preparation_state_label'])->not->toBe('')
            ->and($data['preparation_message'])->not->toBeNull()
            ->and($data['can_retry_preparation'])->toBeTrue()
            ->and($data['preparation_elapsed_seconds'])->toBeInt();
    }
});

test('the shared retry preparation service works for books and users', function () {
    $library = Library::factory()->create();
    $actor = preparationUser($library);
    $userImport = preparationUserImport($library, $actor);
    $bookImport = preparationBookImport($library);
    $userImport->rows()->create([
        'row_number' => 15,
        'raw_payload' => ['first_name' => 'Ana'],
    ]);
    $bookImport->rows()->create([
        'row_number' => 15,
        'raw_payload' => ['title' => 'Naslov'],
    ]);

    $service = app(ImportPreparationRetryService::class);
    $service->retry($bookImport, PrepareBookImportJob::class);
    $service->retry($userImport, PrepareUserImportJob::class);

    expect($bookImport->fresh()->status)->toBe(ImportStatusEnum::Pending)
        ->and($bookImport->rows()->count())->toBe(0)
        ->and($userImport->fresh()->status)->toBe(ImportStatusEnum::Pending)
        ->and($userImport->rows()->count())->toBe(0);

    Queue::assertPushed(PrepareBookImportJob::class);
    Queue::assertPushed(PrepareUserImportJob::class);
});
