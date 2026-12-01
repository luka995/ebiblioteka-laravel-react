<?php

use App\Enums\LibraryRole;
use App\Models\ClassEnrollment;
use App\Models\Library;
use App\Models\SchoolClass;
use App\Models\SchoolYear;
use App\Models\Tag;
use App\Models\User;
use App\Services\ActiveLibraryService;
use App\Services\GlobalSettings;

test('users list exposes tags and current class for the active library and year', function () {
    $library = Library::factory()->create();
    $year = SchoolYear::factory()->forYear(2026)->create();
    $admin = User::factory()->create();
    $admin->libraries()->attach($library->id, ['role' => LibraryRole::LibraryAdmin->value]);
    $user = User::factory()->create([
        'first_name' => 'Ana',
        'last_name' => 'Anić',
        'username' => 'ana.anic',
    ]);
    $user->libraries()->attach($library->id, ['role' => LibraryRole::User->value]);

    $tag = Tag::create(['library_id' => $library->id, 'name' => 'Lektira']);
    $user->tags()->attach($tag->id);

    $class = SchoolClass::factory()->for($library)->for($year)->create([
        'name' => '5-1',
        'grade' => 5,
    ]);
    ClassEnrollment::create([
        'user_id' => $user->id,
        'library_id' => $library->id,
        'school_year_id' => $year->id,
        'class_id' => $class->id,
        'assigned_by_id' => $admin->id,
    ]);

    app(GlobalSettings::class)->set(GlobalSettings::ACTIVE_SCHOOL_YEAR_ID, $year->id);
    app(ActiveLibraryService::class)->set($admin, $library->id);

    $response = $this->actingAs($admin)->getJson('/api/v1/users?per_page=10', [
        'Accept' => 'application/json',
    ])->assertOk();

    $row = collect($response->json('data'))->firstWhere('id', $user->id);

    expect($row)->not->toBeNull()
        ->and($row['tags'][0]['name'])->toBe('Lektira')
        ->and($row['tags'][0]['library_id'])->toBe($library->id)
        ->and($row['class']['name'])->toBe('5-1')
        ->and($row['class']['grade'])->toBe(5);
});
