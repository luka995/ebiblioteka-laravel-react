<?php

namespace App\Jobs;

use App\Enums\RevisionReportStatus;
use App\Models\Library;
use App\Models\RevisionReport;
use App\Services\RevisionReportPdfService;
use App\Services\RevisionReportQueryService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Generise PDF revizijskog izveštaja i cuva ga na privatni disk.
 *
 * Koristi isti `inventory` queue kao inventarna knjiga, da tesko generisanje
 * ne blokira email queue.
 */
class GenerateRevisionReportPdf implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    public bool $failOnTimeout = true;

    public function __construct(public RevisionReport $revisionReport)
    {
        $this->onQueue('inventory');
    }

    public function handle(RevisionReportQueryService $queries, RevisionReportPdfService $pdf): void
    {
        $report = $this->revisionReport->fresh();

        if (! $report instanceof RevisionReport) {
            Log::channel('inventory')->warning('revision_report.missing', [
                'id' => $this->revisionReport->id,
            ]);

            return;
        }

        if ($report->status === RevisionReportStatus::Completed) {
            return;
        }

        $report->update([
            'status' => RevisionReportStatus::Processing,
            'started_at' => now(),
            'failure_reason' => null,
        ]);

        Log::channel('inventory')->info('revision_report.started', [
            'id' => $report->id,
            'library_id' => $report->library_id,
            'from' => $report->from_date?->toDateString(),
            'to' => $report->to_date?->toDateString(),
        ]);

        try {
            $library = $report->library;

            if (! $library instanceof Library) {
                throw new RuntimeException("Biblioteka #{$report->library_id} ne postoji.");
            }

            $data = $queries->build(
                $library,
                (string) $report->from_date?->toDateString(),
                (string) $report->to_date?->toDateString(),
            );
            $contents = $pdf->render($data, $report->locale);

            $path = "{$report->library_id}/zapisnik_o_reviziji_{$report->id}.pdf";
            $disk = Storage::disk('inventory');
            $disk->put($path, $contents);

            $report->update([
                'status' => RevisionReportStatus::Completed,
                'file_path' => $path,
                'file_size' => $disk->size($path) ?: null,
                'finished_at' => now(),
                'failure_reason' => null,
            ]);

            Log::channel('inventory')->info('revision_report.completed', [
                'id' => $report->id,
                'library_id' => $report->library_id,
                'bytes' => $report->file_size,
            ]);
        } catch (Throwable $e) {
            $report->update([
                'status' => RevisionReportStatus::Failed,
                'finished_at' => now(),
                'failure_reason' => Str::limit($e->getMessage(), 1000),
            ]);

            Log::channel('inventory')->error('revision_report.failed', [
                'id' => $report->id,
                'library_id' => $report->library_id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Queue failure callback: pokriva i slucaj kada worker bude prekinut pre
     * nego sto stigne da izvrsi catch blok u handle().
     */
    public function failed(?Throwable $exception): void
    {
        $report = $this->revisionReport->fresh();

        if (! $report instanceof RevisionReport || $report->status === RevisionReportStatus::Completed) {
            return;
        }

        $report->update([
            'status' => RevisionReportStatus::Failed,
            'finished_at' => now(),
            'failure_reason' => Str::limit(
                $exception?->getMessage() ?? 'Generisanje izveštaja je prekinuto.',
                1000,
            ),
        ]);

        Log::channel('inventory')->error('revision_report.failed_callback', [
            'id' => $report->id,
            'library_id' => $report->library_id,
            'error' => $exception?->getMessage(),
        ]);
    }
}
