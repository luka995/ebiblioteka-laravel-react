<?php

namespace App\Services\Imports;

use App\Enums\ImportStatusEnum;
use App\Exceptions\ImportLeaseLostException;
use App\Models\ImportRecord;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ImportLeaseService
{
    public function __construct(private readonly ImportCounterService $counters) {}

    /**
     * @template TImport of ImportRecord
     *
     * @param  class-string<TImport>  $modelClass
     */
    public function claimPreparation(string $modelClass, int $id): ?string
    {
        return DB::transaction(function () use ($modelClass, $id): ?string {
            $import = $this->lockImport($modelClass, $id);

            if ($import === null || $import->status !== ImportStatusEnum::Pending
                || $import->lease_expires_at?->isFuture()) {
                return null;
            }

            $token = (string) Str::uuid();
            $import->rows()->delete();
            $this->counters->reset($import);
            $import->update([
                'processing_token' => $token,
                'lease_expires_at' => $this->expiry(),
                'started_at' => $import->started_at ?? now(),
                'finished_at' => null,
                'failure_code' => null,
                'failure_message' => null,
            ]);

            return $token;
        });
    }

    /**
     * @template TImport of ImportRecord
     *
     * @param  class-string<TImport>  $modelClass
     * @param  Closure(TImport): bool  $canClaim
     * @param  Closure(TImport): void  $recoverRows
     */
    public function claimProcessing(string $modelClass, int $id, Closure $canClaim, Closure $recoverRows): ?string
    {
        return DB::transaction(function () use ($modelClass, $id, $canClaim, $recoverRows): ?string {
            $import = $this->lockImport($modelClass, $id);

            if ($import === null || $import->status !== ImportStatusEnum::Processing
                || $import->lease_expires_at?->isFuture() || ! $canClaim($import)) {
                return null;
            }

            $token = (string) Str::uuid();
            $import->update([
                'processing_token' => $token,
                'lease_expires_at' => $this->expiry(),
                'failure_code' => null,
                'failure_message' => null,
                'finished_at' => null,
            ]);
            $recoverRows($import);

            return $token;
        });
    }

    /**
     * @template TImport of ImportRecord
     * @template TResult
     *
     * @param  class-string<TImport>  $modelClass
     * @param  Closure(TImport): TResult  $callback
     * @return TResult
     */
    public function run(
        string $modelClass,
        int $id,
        string $token,
        ImportStatusEnum $expectedStatus,
        Closure $callback,
    ): mixed {
        return DB::transaction(function () use ($modelClass, $id, $token, $expectedStatus, $callback): mixed {
            $import = $this->lockImport($modelClass, $id);

            if ($import === null || $import->status !== $expectedStatus
                || $import->processing_token !== $token || ! $import->lease_expires_at?->isFuture()) {
                throw new ImportLeaseLostException('The import processing lease is no longer owned.');
            }

            $result = $callback($import);

            if ($import->status === $expectedStatus && $import->processing_token === $token) {
                $import->update(['lease_expires_at' => $this->expiry()]);
            }

            return $result;
        });
    }

    /**
     * @template TImport of ImportRecord
     *
     * @param  class-string<TImport>  $modelClass
     * @return TImport|null
     */
    private function lockImport(string $modelClass, int $id): ?ImportRecord
    {
        return $modelClass::query()->lockForUpdate()->find($id);
    }

    private function expiry(): CarbonInterface
    {
        // Long-running queue workers drže konfiguraciju učitanu na startu.
        // Ako je config stariji od `config/imports.php`, lease bi bio 0 i
        // svaki job bi odmah izgubio lease. Zato uvek postoji bezbedan default.
        return now()->addSeconds(max(1, (int) config('imports.lease_seconds', 360)));
    }
}
