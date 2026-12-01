<?php

use App\DTOs\ImportLifecycleConfigDTO;
use App\Enums\ImportRowStatusEnum;
use App\Enums\ImportStatusEnum;
use App\Models\Library;
use App\Models\User;
use App\Models\UserImport;
use App\Services\Imports\ImportLifecycleService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

function lifecycleUserImport(array $attributes = []): UserImport
{
    $path = 'imports/user-'.uniqid().'.xlsx';
    Storage::disk('user-imports')->put($path, 'test workbook');

    return UserImport::create([
        'library_id' => (int) Library::factory()->create()->getKey(),
        'user_id' => User::factory()->create()->id,
        'original_filename' => 'users.xlsx',
        'file_path' => $path,
        'file_size' => 100,
        'status' => ImportStatusEnum::Ready,
        ...$attributes,
    ]);
}

function userImportLifecycleConfig(): ImportLifecycleConfigDTO
{
    return new ImportLifecycleConfigDTO(
        (string) config('user_imports.disk'),
        (string) config('user_imports.log_channel'),
        'user_imports',
        'user_import',
        'user_import_id',
    );
}

beforeEach(function (): void {
    Storage::fake('user-imports');
});

test('a user import without imported users can be cancelled', function () {
    $import = lifecycleUserImport([
        'processing_token' => (string) Str::uuid(),
        'lease_expires_at' => now()->addMinute(),
    ]);

    $cancelled = app(ImportLifecycleService::class)->cancel($import, userImportLifecycleConfig());

    expect($cancelled->status)->toBe(ImportStatusEnum::Cancelled)
        ->and($cancelled->processing_token === null)->toBeTrue()
        ->and($cancelled->lease_expires_at === null)->toBeTrue()
        ->and($cancelled->finished_at !== null)->toBeTrue();
});

test('a user import with imported users cannot be cancelled or deleted', function () {
    $import = lifecycleUserImport(['imported_rows' => 1]);
    $lifecycle = app(ImportLifecycleService::class);

    expect(fn () => $lifecycle->cancel($import, userImportLifecycleConfig()))->toThrow(HttpException::class);
    expect(fn () => $lifecycle->delete($import, userImportLifecycleConfig()))->toThrow(HttpException::class);
    expect($import->fresh() !== null)->toBeTrue()
        ->and(Storage::disk('user-imports')->exists($import->file_path))->toBeTrue();
});

test('a linked user row counts as imported even when the counter is stale', function () {
    $import = lifecycleUserImport();
    $import->rows()->create([
        'row_number' => 2,
        'raw_payload' => ['username' => 'reader'],
        'status' => ImportRowStatusEnum::Imported,
        'user_id' => User::factory()->create()->getKey(),
    ]);

    expect(fn () => app(ImportLifecycleService::class)->cancel($import, userImportLifecycleConfig()))
        ->toThrow(HttpException::class);
});

test('deleting a user import removes its stored file', function () {
    $import = lifecycleUserImport();
    $path = $import->file_path;

    app(ImportLifecycleService::class)->delete($import, userImportLifecycleConfig());

    expect(UserImport::find($import->getKey()))->toBeNull()
        ->and(Storage::disk('user-imports')->exists($path))->toBeFalse();
});

test('a processing user import must be cancelled before deletion', function () {
    $import = lifecycleUserImport([
        'status' => ImportStatusEnum::Processing,
        'processing_token' => (string) Str::uuid(),
        'lease_expires_at' => now()->addMinute(),
    ]);
    $lifecycle = app(ImportLifecycleService::class);

    expect(fn () => $lifecycle->delete($import, userImportLifecycleConfig()))->toThrow(HttpException::class);

    $lifecycle->cancel($import, userImportLifecycleConfig());
    $lifecycle->delete($import, userImportLifecycleConfig());

    expect(UserImport::find($import->getKey()))->toBeNull();
});
