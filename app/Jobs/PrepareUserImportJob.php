<?php

namespace App\Jobs;

use App\DTOs\UserImportRowDataDTO;
use App\Enums\ImportFailureStageEnum;
use App\Enums\ImportRowStatusEnum;
use App\Enums\ImportStatusEnum;
use App\Enums\UserImportFailureEnum;
use App\Exceptions\ImportLeaseLostException;
use App\Exceptions\UserImportFileException;
use App\Http\Middleware\SetLocale;
use App\Models\UserImport;
use App\Services\ExcelImports\ExcelImportReader;
use App\Services\Imports\ImportCounterService;
use App\Services\Imports\ImportLeaseService;
use App\Services\UserImports\UserImportMapper;
use Closure;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Traits\Localizable;
use OpenSpout\Common\Exception\OpenSpoutException;
use Throwable;

class PrepareUserImportJob implements ShouldQueue
{
    use Localizable;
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

    public function handle(
        ExcelImportReader $reader,
        UserImportMapper $mapper,
        ImportLeaseService $leases,
        ImportCounterService $counters,
    ): void {
        $this->withLocale($this->locale, fn () => $this->prepare($reader, $mapper, $leases, $counters));
    }

    private function prepare(
        ExcelImportReader $reader,
        UserImportMapper $mapper,
        ImportLeaseService $leases,
        ImportCounterService $counters,
    ): void {
        $token = $leases->claimPreparation(UserImport::class, $this->userImportId);

        if ($token === null) {
            $this->log('info', 'user_import.preparation_skipped');

            return;
        }

        $this->log('info', 'user_import.preparing');

        try {
            $import = UserImport::findOrFail($this->userImportId);
            $path = Storage::disk(config('user_imports.disk'))->path($import->file_path);
            $header = $reader->header($path, $mapper, (int) config('user_imports.header_scan_rows'))
                ?? throw new UserImportFileException(UserImportFailureEnum::MissingColumns);
            $chunk = [];
            $seen = [
                'username' => [],
                'email' => [],
                'jmbg' => [],
            ];
            $count = 0;

            foreach ($reader->rows($path, $header, $mapper) as $row) {
                if (++$count > config('user_imports.max_rows')) {
                    throw new UserImportFileException(UserImportFailureEnum::TooManyRows);
                }

                $chunk[] = $this->record($row, $seen);

                if (count($chunk) >= config('user_imports.prepare_chunk_size')) {
                    if (! $this->flush($chunk, $token, $leases, $counters)) {
                        return;
                    }

                    $chunk = [];
                }
            }

            if ($count === 0) {
                throw new UserImportFileException(UserImportFailureEnum::NoRows);
            }

            if ($chunk !== [] && ! $this->flush($chunk, $token, $leases, $counters)) {
                return;
            }

            $this->withLease($leases, $token, function (UserImport $import) use ($header, $counters): void {
                $counters->update($import);
                $import->update([
                    'status' => ImportStatusEnum::Ready,
                    'sheet_name' => $header->sheetName,
                    'headers' => $header->headers,
                    'column_map' => $header->columnMap,
                    'processing_token' => null,
                    'lease_expires_at' => null,
                ]);
                $this->log('info', 'user_import.prepared', ['total_rows' => $import->total_rows]);
            });
        } catch (UserImportFileException|OpenSpoutException $e) {
            $failure = $e instanceof UserImportFileException ? $e->failureCode : UserImportFailureEnum::FileUnreadable;
            $this->withLease(
                $leases,
                $token,
                fn (UserImport $import) => $this->markFailed($import, $failure, $counters),
            );
        } catch (Throwable $e) {
            $this->log('error', 'user_import.preparation_error', ['exception' => $e::class]);
            $this->withLease($leases, $token, function (UserImport $import) use ($counters): void {
                if ($this->attempts() >= $this->tries) {
                    $this->markFailed($import, UserImportFailureEnum::JobFailed, $counters);
                } else {
                    $import->update(['processing_token' => null, 'lease_expires_at' => null]);
                }
            });

            throw $e;
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->log('error', 'user_import.preparation_exhausted', [
            'exception' => $exception !== null ? $exception::class : null,
        ]);
        $this->withLocale($this->locale, fn () => DB::transaction(function (): void {
            $import = UserImport::lockForUpdate()->find($this->userImportId);

            if ($import === null || $import->status !== ImportStatusEnum::Pending) {
                return;
            }

            if ($import->lease_expires_at?->isFuture()) {
                $this->log('warning', 'user_import.failure_deferred_to_lease_recovery');

                return;
            }

            $this->markFailed($import, UserImportFailureEnum::JobFailed, app(ImportCounterService::class));
        }));
    }

    private function withLease(ImportLeaseService $leases, string $token, Closure $callback): bool
    {
        try {
            $leases->run(
                UserImport::class,
                $this->userImportId,
                $token,
                ImportStatusEnum::Pending,
                $callback,
            );

            return true;
        } catch (ImportLeaseLostException) {
            $this->log('warning', 'user_import.lease_lost');

            return false;
        }
    }

    /**
     * @param  array<string, array<string, true>>  $seen
     * @return array<string, mixed>
     */
    private function record(UserImportRowDataDTO $row, array &$seen): array
    {
        $payload = $row->payload;
        $failure = $row->failureCode;

        if ($failure === null) {
            foreach (['username', 'email', 'jmbg'] as $field) {
                $value = $payload[$field] ?? null;

                if (! filled($value)) {
                    continue;
                }

                $key = $field === 'jmbg'
                    ? (string) $value
                    : mb_strtolower(trim((string) $value), 'UTF-8');

                if (isset($seen[$field][$key])) {
                    $failure = match ($field) {
                        'username' => UserImportFailureEnum::DuplicateUsername,
                        'email' => UserImportFailureEnum::DuplicateEmail,
                        'jmbg' => UserImportFailureEnum::DuplicateJmbg,
                    };

                    break;
                }

                $seen[$field][$key] = true;
            }
        }

        return [
            'user_import_id' => $this->userImportId,
            'row_number' => $row->rowNumber,
            'raw_payload' => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'first_name' => $payload['first_name'] ?? null,
            'last_name' => $payload['last_name'] ?? null,
            'username' => $payload['username'] ?? null,
            'email' => $payload['email'] ?? null,
            'jmbg' => $payload['jmbg'] ?? null,
            'class_name' => $payload['class'] ?? null,
            'tags' => json_encode($payload['tags'] ?? [], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'status' => $failure === null ? ImportRowStatusEnum::Pending->value : ImportRowStatusEnum::Failed->value,
            'failure_stage' => $failure === null ? null : ImportFailureStageEnum::Preparation->value,
            'failure_code' => $failure?->value,
            'failure_message' => $failure?->getLabel(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $chunk
     */
    private function flush(
        array $chunk,
        string $token,
        ImportLeaseService $leases,
        ImportCounterService $counters,
    ): bool {
        return $this->withLease($leases, $token, function (UserImport $import) use ($chunk, $counters): void {
            $import->rows()->insert($chunk);
            $counters->update($import);
            $this->log('info', 'user_import.chunk_prepared', ['total_rows' => $import->total_rows]);
        });
    }

    private function markFailed(
        UserImport $import,
        UserImportFailureEnum $failure,
        ImportCounterService $counters,
    ): void {
        $import->rows()->delete();
        $counters->reset($import);
        $import->update([
            'status' => ImportStatusEnum::Failed,
            'failure_code' => $failure,
            'failure_message' => $failure->getLabel(),
            'finished_at' => now(),
            'processing_token' => null,
            'lease_expires_at' => null,
        ]);
        $this->log('error', 'user_import.preparation_failed', ['failure' => $failure->value]);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function log(string $level, string $event, array $context = []): void
    {
        Log::channel(config('user_imports.log_channel'))->log($level, $event, ['user_import_id' => $this->userImportId] + $context);
    }
}
