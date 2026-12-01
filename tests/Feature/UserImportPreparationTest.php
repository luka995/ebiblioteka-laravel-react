<?php

use App\Enums\ImportFailureStageEnum;
use App\Enums\ImportRowStatusEnum;
use App\Enums\ImportStatusEnum;
use App\Enums\UserImportFailureEnum;
use App\Jobs\PrepareUserImportJob;
use App\Models\Library;
use App\Models\User;
use App\Models\UserImport;
use App\Services\ExcelImports\ExcelImportReader;
use App\Services\Imports\ImportCounterService;
use App\Services\Imports\ImportLeaseService;
use App\Services\UserImports\UserImportMapper;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

function userImportWorkbook(array $rows, string $filename = 'users.xlsx'): string
{
    $temporaryPath = tempnam(sys_get_temp_dir(), 'user-import-');
    test()->beforeApplicationDestroyed(fn () => unlink($temporaryPath));
    $writer = new Writer;
    $writer->openToFile($temporaryPath);
    $writer->getCurrentSheet()->setName('Users');

    foreach ($rows as $values) {
        $writer->addRow(Row::fromValues($values));
    }

    $writer->close();
    Storage::disk('user-imports')->put($filename, file_get_contents($temporaryPath));

    return $filename;
}

function pendingUserImport(array $attributes = []): UserImport
{
    return UserImport::create([
        'library_id' => Library::factory()->create()->id,
        'user_id' => User::factory()->create()->id,
        'original_filename' => 'users.xlsx',
        'file_path' => 'users.xlsx',
        'file_size' => 100,
        'status' => ImportStatusEnum::Pending,
        ...$attributes,
    ]);
}

beforeEach(function (): void {
    Storage::fake('user-imports');
});

test('preparation stores parsed user rows and counter state without processing accounts', function () {
    $filePath = userImportWorkbook([
        ['Ime', 'Prezime', 'Korisnicko ime', 'Email', 'JMBG', 'Odeljenje', 'Tagovi'],
        ['Ana', 'Ivic', 'ana-01', 'ANA@example.com', '0123456789012', 'I-1', 'Ucenici, biblioteka, Ucenici'],
        ['Marko', 'Markovic', '', '', '', '', ''],
        ['', '', '', '', '', '', ''],
    ]);
    $import = pendingUserImport(['file_path' => $filePath]);

    PrepareUserImportJob::dispatchSync($import->id);

    $import->refresh();
    $rows = $import->rows()->orderBy('row_number')->get();

    expect($import->status)->toBe(ImportStatusEnum::Ready)
        ->and($import->sheet_name)->toBe('Users')
        ->and($import->headers)->toBe(['Ime', 'Prezime', 'Korisnicko ime', 'Email', 'JMBG', 'Odeljenje', 'Tagovi'])
        ->and($import->total_rows)->toBe(2)
        ->and($import->pending_rows)->toBe(1)
        ->and($import->preparation_failed_rows)->toBe(1)
        ->and($import->failed_rows)->toBe(1)
        ->and($rows)->toHaveCount(2)
        ->and($rows[0]->row_number)->toBe(2)
        ->and($rows[0]->email)->toBe('ana@example.com')
        ->and($rows[0]->jmbg)->toBe('0123456789012')
        ->and($rows[0]->class_name)->toBe('I-1')
        ->and($rows[0]->tags)->toBe(['Ucenici', 'biblioteka'])
        ->and($rows[0]->status)->toBe(ImportRowStatusEnum::Pending)
        ->and($rows[1]->status)->toBe(ImportRowStatusEnum::Failed)
        ->and($rows[1]->failure_stage)->toBe(ImportFailureStageEnum::Preparation)
        ->and($rows[1]->failure_code)->toBe(UserImportFailureEnum::MissingUsername)
        ->and($rows[0]->user_id)->toBeNull();
});

test('preparation marks duplicate identities within the file as failed', function () {
    $filePath = userImportWorkbook([
        ['Ime', 'Prezime', 'Korisnicko ime', 'Email', 'JMBG'],
        ['Ana', 'Anic', 'ana', 'ana@example.com', '0101990123456'],
        ['Marko', 'Markovic', 'ana', 'marko@example.com', ''],
        ['Jelena', 'Jovanovic', 'jelena', 'ana@example.com', ''],
        ['Petar', 'Petrovic', 'petar', 'petar@example.com', '0101990123456'],
    ]);
    $import = pendingUserImport(['file_path' => $filePath]);

    PrepareUserImportJob::dispatchSync($import->id);

    $rows = $import->rows()->orderBy('row_number')->get();

    expect($rows)->toHaveCount(4)
        ->and($rows[0]->status)->toBe(ImportRowStatusEnum::Pending)
        ->and($rows[1]->status)->toBe(ImportRowStatusEnum::Failed)
        ->and($rows[1]->failure_code)->toBe(UserImportFailureEnum::DuplicateUsername)
        ->and($rows[2]->status)->toBe(ImportRowStatusEnum::Failed)
        ->and($rows[2]->failure_code)->toBe(UserImportFailureEnum::DuplicateEmail)
        ->and($rows[3]->status)->toBe(ImportRowStatusEnum::Failed)
        ->and($rows[3]->failure_code)->toBe(UserImportFailureEnum::DuplicateJmbg);
});

test('live preparation lease is not taken over', function () {
    $import = pendingUserImport([
        'processing_token' => (string) Str::uuid(),
        'lease_expires_at' => now()->addMinute(),
        'total_rows' => 12,
    ]);

    (new PrepareUserImportJob($import->id))->handle(
        app(ExcelImportReader::class),
        app(UserImportMapper::class),
        app(ImportLeaseService::class),
        app(ImportCounterService::class),
    );

    expect($import->fresh()->processing_token)->toBe($import->processing_token)
        ->and($import->fresh()->total_rows)->toBe(12);
});

test('recovery requeues only stale pending imports once', function () {
    Queue::fake();
    $stale = pendingUserImport();
    $stale->forceFill(['updated_at' => now()->subMinutes(20)])->save();
    pendingUserImport();

    $this->artisan('user-imports:recover')->expectsOutput('Recovered 1 import(s).')->assertSuccessful();
    $this->artisan('user-imports:recover')->expectsOutput('Recovered 0 import(s).')->assertSuccessful();

    Queue::assertPushed(PrepareUserImportJob::class, fn (PrepareUserImportJob $job): bool => $job->userImportId === $stale->id);
    Queue::assertPushed(PrepareUserImportJob::class, 1);
});
