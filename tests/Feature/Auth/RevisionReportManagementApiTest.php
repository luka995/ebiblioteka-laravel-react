<?php

use App\DTOs\RevisionReportDTO;
use App\Enums\LibraryRole;
use App\Enums\RevisionReportStatus;
use App\Jobs\GenerateRevisionReportPdf;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookCopyConfirmation;
use App\Models\Library;
use App\Models\RevisionReport;
use App\Models\User;
use App\Services\RevisionReportPdfService;
use App\Services\RevisionReportQueryService;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

function revisionManagementHeaders(): array
{
    return [
        'Origin' => 'http://localhost:3001',
        'Accept' => 'application/json',
    ];
}

function revisionManagementLibrary(): Library
{
    return Library::factory()->create();
}

function revisionManagementRecord(Library $library, array $attributes = []): RevisionReport
{
    return RevisionReport::create(array_merge([
        'library_id' => $library->id,
        'user_id' => User::factory()->create()->id,
        'status' => RevisionReportStatus::Pending,
        'from_date' => '2026-01-01',
        'to_date' => '2026-12-31',
        'locale' => 'sr-Latn',
    ], $attributes));
}

test('store creates a pending report and dispatches generation', function () {
    Queue::fake();

    $library = revisionManagementLibrary();
    $admin = User::factory()->superAdmin()->create();
    $this->withSession(['active_library_id' => $library->id]);

    $response = $this->actingAs($admin)->postJson('/api/v1/revision-reports', [
        'from' => '2026-01-01',
        'to' => '2026-12-31',
    ], revisionManagementHeaders());

    $response->assertCreated()
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.from_date', '01.01.2026.')
        ->assertJsonPath('data.to_date', '31.12.2026.');

    Queue::assertPushed(GenerateRevisionReportPdf::class);

    expect(RevisionReport::where('library_id', $library->id)->count())->toBe(1);
});

test('the generation job stores a private pdf and marks the report completed', function () {
    Storage::fake('inventory');

    $library = revisionManagementLibrary();
    $book = Book::factory()->for($library)->create(['name' => 'Naslov za reviziju']);
    $copy = BookCopy::factory()->for($library)->for($book)->create(['order_number' => '1']);
    BookCopyConfirmation::factory()->forCopy($copy)->create(['confirmed_on' => '2026-03-01']);

    $report = revisionManagementRecord($library);
    (new GenerateRevisionReportPdf($report))->handle(
        app(RevisionReportQueryService::class),
        app(RevisionReportPdfService::class),
    );

    $report->refresh();

    expect($report->status)->toBe(RevisionReportStatus::Completed)
        ->and($report->file_path)->not->toBeNull()
        ->and($report->file_size)->toBeGreaterThan(0);

    Storage::disk('inventory')->assertExists($report->file_path);

    $response = $this->actingAs(User::factory()->superAdmin()->create())
        ->withSession(['active_library_id' => $library->id])
        ->get("/api/v1/revision-reports/{$report->id}/download", revisionManagementHeaders());

    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('application/pdf')
        ->and(str_starts_with($response->streamedContent(), '%PDF'))->toBeTrue();
});

test('the generation job marks a failed report', function () {
    Storage::fake('inventory');

    $library = revisionManagementLibrary();
    $report = revisionManagementRecord($library);

    $pdf = new class extends RevisionReportPdfService
    {
        public function render(RevisionReportDTO $report, string $locale): string
        {
            throw new RuntimeException('PDF nije generisan.');
        }
    };

    try {
        (new GenerateRevisionReportPdf($report))->handle(app(RevisionReportQueryService::class), $pdf);
    } catch (Throwable) {
        // Ocekivano: posao baca gresku i status ostaje failed.
    }

    expect($report->refresh()->status)->toBe(RevisionReportStatus::Failed)
        ->and($report->failure_reason)->toContain('PDF nije generisan');
});

test('the report list is scoped to the active library', function () {
    $library = revisionManagementLibrary();
    $other = revisionManagementLibrary();
    $admin = User::factory()->superAdmin()->create();
    $this->withSession(['active_library_id' => $library->id]);

    $own = revisionManagementRecord($library);
    revisionManagementRecord($other);

    $response = $this->actingAs($admin)->getJson('/api/v1/revision-reports', revisionManagementHeaders());

    $response->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $own->id)
        ->assertJsonPath('data.0.status', 'pending');
});

test('download is rejected until the report is completed', function () {
    $library = revisionManagementLibrary();
    $admin = User::factory()->superAdmin()->create();
    $this->withSession(['active_library_id' => $library->id]);
    $report = revisionManagementRecord($library);

    $this->actingAs($admin)
        ->getJson("/api/v1/revision-reports/{$report->id}/download", revisionManagementHeaders())
        ->assertStatus(409);
});

test('report generation validates the period and staff permissions', function () {
    $library = revisionManagementLibrary();
    $admin = User::factory()->superAdmin()->create();
    $this->withSession(['active_library_id' => $library->id]);

    $this->actingAs($admin)->postJson('/api/v1/revision-reports', [
        'from' => '2026-12-31',
        'to' => '2026-01-01',
    ], revisionManagementHeaders())
        ->assertUnprocessable()
        ->assertJsonValidationErrors('to');

    $member = User::factory()->create();
    $member->libraries()->attach($library->id, ['role' => LibraryRole::User->value]);

    $this->actingAs($member)->getJson('/api/v1/revision-reports', revisionManagementHeaders())
        ->assertForbidden();
});

test('superadmin can delete a report and its pdf file', function () {
    Storage::fake('inventory');

    $library = revisionManagementLibrary();
    $report = revisionManagementRecord($library, [
        'status' => RevisionReportStatus::Completed,
    ]);
    $report->update(['file_path' => "{$library->id}/zapisnik_o_reviziji_{$report->id}.pdf"]);
    Storage::disk('inventory')->put($report->file_path, '%PDF-test');

    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)
        ->deleteJson("/api/v1/revision-reports/{$report->id}", [], revisionManagementHeaders())
        ->assertNoContent();

    expect(RevisionReport::find($report->id))->toBeNull();
    Storage::disk('inventory')->assertMissing($report->file_path);
});

test('only superadmin and library admin can delete a report', function () {
    Storage::fake('inventory');

    $library = revisionManagementLibrary();
    $report = revisionManagementRecord($library, [
        'status' => RevisionReportStatus::Completed,
    ]);
    $report->update(['file_path' => "{$library->id}/zapisnik_o_reviziji_{$report->id}.pdf"]);
    Storage::disk('inventory')->put($report->file_path, '%PDF-test');

    $librarian = User::factory()->create();
    $librarian->libraries()->attach($library->id, ['role' => LibraryRole::Librarian->value]);

    $this->actingAs($librarian)
        ->deleteJson("/api/v1/revision-reports/{$report->id}", [], revisionManagementHeaders())
        ->assertForbidden();

    $admin = User::factory()->create();
    $admin->libraries()->attach($library->id, ['role' => LibraryRole::LibraryAdmin->value]);

    $this->actingAs($admin)
        ->deleteJson("/api/v1/revision-reports/{$report->id}", [], revisionManagementHeaders())
        ->assertNoContent();

    expect(RevisionReport::find($report->id))->toBeNull();
    Storage::disk('inventory')->assertMissing($report->file_path);
});
