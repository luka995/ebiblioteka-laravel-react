<?php

use App\Enums\ImportStatusEnum;
use App\Models\Library;
use App\Models\SchoolClass;
use App\Models\SchoolYear;
use App\Models\User;
use App\Models\UserImport;

test('user import stores the school year snapshot and row enrollment data', function () {
    $library = Library::factory()->create();
    $schoolYear = SchoolYear::factory()->create();
    $import = UserImport::create([
        'library_id' => $library->id,
        'school_year_id' => $schoolYear->id,
        'user_id' => User::factory()->create()->id,
        'original_filename' => 'users.xlsx',
        'file_path' => 'users.xlsx',
        'file_size' => 100,
        'status' => ImportStatusEnum::Pending,
    ]);
    $class = SchoolClass::factory()->for($library)->for($schoolYear)->create([
        'name' => '5-1',
        'grade' => 5,
    ]);
    $row = $import->rows()->create([
        'row_number' => 15,
        'raw_payload' => ['first_name' => 'Ana', 'last_name' => 'Anić', 'username' => 'ana.anic'],
        'class_id' => $class->id,
        'bar_code' => '1234567890128',
    ]);

    expect($import->refresh()->schoolYear->is($schoolYear))->toBeTrue()
        ->and($row->refresh()->schoolClass->is($class))->toBeTrue()
        ->and($row->bar_code)->toBe('1234567890128');
});
