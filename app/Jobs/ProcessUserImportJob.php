<?php

namespace App\Jobs;

use App\Enums\ImportRowStatusEnum;
use App\Enums\ImportStatusEnum;
use App\Enums\UserImportFailureEnum;
use App\Exceptions\ImportLeaseLostException;
use App\Http\Middleware\SetLocale;
use App\Models\UserImport;
use App\Services\Imports\ImportCounterService;
use App\Services\Imports\ImportLeaseService;
use App\Services\UserImports\UserImportRowProcessor;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessUserImportJob extends ProcessImportJob
{
    use Queueable;

    public int $tries;

    public int $timeout;

    private string $locale;

    public function __construct(public int $userImportId)
    {
        $this->tries = (int) config('user_imports.tries');
        $this->timeout = (int) config('user_imports.timeout');
        $this->locale = in_array(app()->getLocale(), SetLocale::LOCALES, true)
            ? app()->getLocale() : SetLocale::DEFAULT;
        $this->onQueue(config('user_imports.queue'));
    }

    protected function importModelClass(): string
    {
        return UserImport::class;
    }

    protected function importId(): int
    {
        return $this->userImportId;
    }

    protected function importType(): string
    {
        return 'user';
    }

    protected function locale(): string
    {
        return $this->locale;
    }

    protected function failureCode(): UserImportFailureEnum
    {
        return UserImportFailureEnum::JobFailed;
    }

    protected function queueFailureException(?Throwable $exception): ?string
    {
        return $exception?->getMessage();
    }

    public function handle(
        ImportLeaseService $leases,
        UserImportRowProcessor $processor,
        ImportCounterService $counters,
    ): void {
        $this->withLocale($this->locale, fn () => $this->process($leases, $processor, $counters));
    }

    private function process(
        ImportLeaseService $leases,
        UserImportRowProcessor $processor,
        ImportCounterService $counters,
    ): void {
        $token = $leases->claimProcessing(
            UserImport::class,
            $this->userImportId,
            static fn (UserImport $import): bool => true,
            static fn (UserImport $import) => $import->rows()
                ->whereNotNull('processing_requested_at')
                ->where('status', ImportRowStatusEnum::Processing)
                ->update(['status' => ImportRowStatusEnum::Pending]),
        );

        if ($token === null) {
            return;
        }

        try {
            $started = microtime(true);
            $batchSize = (int) config('user_imports.processing_batch_size');
            $ids = UserImport::findOrFail($this->userImportId)->rows()
                ->where('status', ImportRowStatusEnum::Pending)
                ->whereNotNull('processing_requested_at')
                ->orderBy('row_number')
                ->limit($batchSize)
                ->pluck('id');

            foreach ($ids as $id) {
                if (microtime(true) - $started >= max(1, $this->timeout - 5)) {
                    break;
                }

                $processor->process($this->userImportId, $id, $token);
            }

            $leases->run(
                UserImport::class,
                $this->userImportId,
                $token,
                ImportStatusEnum::Processing,
                function (UserImport $import) use ($counters): void {
                    $counters->finishBatch($import);
                    $import->update(['processing_token' => null, 'lease_expires_at' => null]);
                    Log::channel(config('user_imports.log_channel'))->info('user_import.batch_processed', [
                        'user_import_id' => $import->id,
                        'processed_rows' => $import->processed_rows,
                        'imported_rows' => $import->imported_rows,
                        'failed_rows' => $import->failed_rows,
                        'status' => $import->status->value,
                    ]);

                    if ($import->status === ImportStatusEnum::Processing) {
                        self::dispatch($import->id)->afterCommit();
                    }
                },
            );
        } catch (ImportLeaseLostException) {
            Log::channel(config('user_imports.log_channel'))->warning(
                'user_import.processing_lease_lost',
                ['user_import_id' => $this->userImportId],
            );
        } catch (Throwable $exception) {
            Log::channel(config('user_imports.log_channel'))->error('user_import.processing_error', [
                'user_import_id' => $this->userImportId,
                'exception' => $exception::class,
            ]);

            try {
                $leases->run(
                    UserImport::class,
                    $this->userImportId,
                    $token,
                    ImportStatusEnum::Processing,
                    function (UserImport $import) use ($counters): void {
                        if ($this->attempts() >= $this->tries) {
                            $this->markFailed($import, $counters);
                        }

                        $import->update(['processing_token' => null, 'lease_expires_at' => null]);
                    },
                );
            } catch (ImportLeaseLostException) {
                Log::channel(config('user_imports.log_channel'))->warning(
                    'user_import.processing_failure_lease_lost',
                    ['user_import_id' => $this->userImportId],
                );
            }

            throw $exception;
        }
    }
}
