<?php

namespace App\Jobs;

use App\Enums\BookImportFailureEnum;
use App\Enums\BookImportModeEnum;
use App\Enums\ImportFailureStageEnum;
use App\Enums\ImportRowStatusEnum;
use App\Enums\ImportStatusEnum;
use App\Exceptions\ImportLeaseLostException;
use App\Http\Middleware\SetLocale;
use App\Models\BookImport;
use App\Services\BookImports\BookImportRowProcessor;
use App\Services\Imports\ImportCounterService;
use App\Services\Imports\ImportLeaseService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Traits\Localizable;
use LogicException;
use Throwable;

class ProcessBookImportJob implements ShouldQueue
{
    use Localizable;
    use Queueable;

    public int $tries;

    public int $timeout;

    private string $locale;

    public function __construct(public int $bookImportId, public BookImportModeEnum $mode = BookImportModeEnum::IsbnCheck)
    {
        $this->tries = (int) config('book_imports.tries');
        $this->timeout = (int) config('book_imports.timeout');
        $this->locale = in_array(app()->getLocale(), SetLocale::LOCALES, true) ? app()->getLocale() : SetLocale::DEFAULT;
        $this->onQueue(config('book_imports.queue'));
    }

    public function handle(ImportLeaseService $leases, BookImportRowProcessor $processor, ImportCounterService $counters): void
    {
        $this->withLocale($this->locale, function () use ($leases, $processor, $counters): void {
            $token = $leases->claimProcessing(
                BookImport::class,
                $this->bookImportId,
                function (BookImport $import): bool {
                    $hasModeMismatch = $import->rows()->whereNotNull('processing_requested_at')
                        ->whereIn('status', [ImportRowStatusEnum::Pending, ImportRowStatusEnum::Processing])
                        ->where(fn ($query) => $query->where('attempt_mode', '!=', $this->mode)
                            ->orWhereNull('attempt_mode'))
                        ->exists();

                    if ($hasModeMismatch) {
                        Log::channel(config('book_imports.log_channel'))->warning(
                            'book_import.mode_mismatch',
                            ['book_import_id' => $import->id],
                        );
                    }

                    return ! $hasModeMismatch;
                },
                fn (BookImport $import) => $import->rows()->whereNotNull('processing_requested_at')
                    ->where('attempt_mode', $this->mode)
                    ->where('status', ImportRowStatusEnum::Processing)
                    ->update(['status' => ImportRowStatusEnum::Pending]),
            );

            if ($token === null) {
                return;
            }

            try {
                $started = microtime(true);
                $budget = $this->mode === BookImportModeEnum::IsbnCheck ? $this->lookupBudget() : 0;

                if ($this->mode === BookImportModeEnum::IsbnCheck && $budget >= $this->timeout) {
                    throw new LogicException('The configured ISBN request budget must be shorter than the import job timeout.');
                }

                $batchSize = (int) config(
                    $this->mode === BookImportModeEnum::ExcelDirect
                        ? 'book_imports.excel_batch_size'
                        : 'book_imports.standard_batch_size'
                );
                $ids = BookImport::findOrFail($this->bookImportId)->rows()
                    ->where('status', ImportRowStatusEnum::Pending)
                    ->where('attempt_mode', $this->mode)->whereNotNull('processing_requested_at')
                    ->orderBy('row_number')->limit($batchSize)->pluck('id');

                foreach ($ids as $id) {
                    if (microtime(true) - $started + $budget >= $this->timeout) {
                        break;
                    }

                    $processor->process($this->bookImportId, $id, $token);
                }

                $leases->run(
                    BookImport::class,
                    $this->bookImportId,
                    $token,
                    ImportStatusEnum::Processing,
                    function (BookImport $import) use ($counters): void {
                        $counters->finishBatch($import);
                        $import->update(['processing_token' => null, 'lease_expires_at' => null]);
                        Log::channel(config('book_imports.log_channel'))->info('book_import.batch_processed', [
                            'book_import_id' => $import->id, 'processed_rows' => $import->processed_rows,
                            'imported_rows' => $import->imported_rows, 'failed_rows' => $import->failed_rows,
                            'status' => $import->status->value,
                        ]);

                        if ($import->status === ImportStatusEnum::Processing) {
                            self::dispatch($import->id, $this->mode)->afterCommit();
                        }
                    },
                );
            } catch (ImportLeaseLostException) {
                Log::channel(config('book_imports.log_channel'))->warning('book_import.processing_lease_lost', ['book_import_id' => $this->bookImportId]);
            } catch (Throwable $e) {
                Log::channel(config('book_imports.log_channel'))->error('book_import.processing_error', [
                    'book_import_id' => $this->bookImportId, 'exception' => $e::class,
                ]);

                try {
                    $leases->run(
                        BookImport::class,
                        $this->bookImportId,
                        $token,
                        ImportStatusEnum::Processing,
                        function (BookImport $import) use ($counters): void {
                            if ($this->attempts() >= $this->tries) {
                                $this->markFailed($import, $counters);
                            }

                            $import->update(['processing_token' => null, 'lease_expires_at' => null]);
                        },
                    );
                } catch (ImportLeaseLostException) {
                    Log::channel(config('book_imports.log_channel'))->warning('book_import.processing_failure_lease_lost', ['book_import_id' => $this->bookImportId]);
                }

                throw $e;
            }
        });
    }

    public function failed(?Throwable $exception): void
    {
        Log::channel(config('book_imports.log_channel'))->error('book_import.queue_failed', [
            'book_import_id' => $this->bookImportId, 'exception' => $exception === null ? null : $exception::class,
        ]);
        $this->withLocale($this->locale, fn () => DB::transaction(function (): void {
            $import = BookImport::lockForUpdate()->find($this->bookImportId);

            if ($import === null || $import->status !== ImportStatusEnum::Processing) {
                return;
            }

            if ($import->lease_expires_at?->isFuture()) {
                Log::channel(config('book_imports.log_channel'))->warning('book_import.processing_failure_deferred', ['book_import_id' => $import->id]);

                return;
            }

            $this->markFailed($import, app(ImportCounterService::class));
            $import->update(['processing_token' => null, 'lease_expires_at' => null]);
        }));
    }

    private function markFailed(BookImport $import, ImportCounterService $counters): void
    {
        $import->rows()->whereNotNull('processing_requested_at')
            ->whereIn('status', [ImportRowStatusEnum::Pending, ImportRowStatusEnum::Processing])
            ->update([
                'status' => ImportRowStatusEnum::Failed,
                'failure_stage' => ImportFailureStageEnum::Processing,
                'failure_code' => BookImportFailureEnum::JobFailed,
                'failure_message' => BookImportFailureEnum::JobFailed->getLabel(),
                'completed_attempts' => DB::raw("completed_attempts + CASE WHEN status = 'processing' THEN 1 ELSE 0 END"),
                'processing_requested_at' => null,
                'processed_at' => now(),
            ]);
        $counters->update($import);
        $import->update([
            'status' => ImportStatusEnum::Failed,
            'failure_code' => BookImportFailureEnum::JobFailed,
            'failure_message' => BookImportFailureEnum::JobFailed->getLabel(),
            'finished_at' => now(),
        ]);
        Log::channel(config('book_imports.log_channel'))->error('book_import.processing_failed', ['book_import_id' => $import->id]);
    }

    private function lookupBudget(): float
    {
        return (max(1, (int) config('isbn.nbs.max_results', 3)) + 1)
            * (max(0, (int) config('isbn.http_retries', 2)) + 1)
            * ((int) config('isbn.timeout', 8) + max(0, (float) config('isbn.nbs.crawl_delay', 1))
                + max(0, (int) config('isbn.http_retry_delay_ms', 250)) / 1000)
            + 10;
    }
}
