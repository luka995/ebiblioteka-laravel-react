<?php

namespace App\Services\Imports;

use App\DTOs\ImportLifecycleConfigDTO;
use App\Enums\ImportStatusEnum;
use App\Models\ImportRecord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ImportLifecycleService
{
    /**
     * @template TImport of ImportRecord
     *
     * @param  TImport  $import
     * @return TImport
     */
    public function cancel(ImportRecord $import, ImportLifecycleConfigDTO $config): ImportRecord
    {
        return DB::transaction(function () use ($import, $config): ImportRecord {
            /** @var ImportRecord $import */
            $import = $import->newQuery()->lockForUpdate()->where('id', $import->getKey())->firstOrFail();

            if (! \in_array($import->status, [
                ImportStatusEnum::Pending,
                ImportStatusEnum::Ready,
                ImportStatusEnum::Processing,
            ], true)) {
                abort(409, __($config->translationNamespace.'.errors.not_cancellable'));
            }

            $this->ensureNothingImported($import, $config, 'cannot_cancel_imported');

            $import->update([
                'status' => ImportStatusEnum::Cancelled,
                'processing_token' => null,
                'lease_expires_at' => null,
                'finished_at' => now(),
                'failure_code' => null,
                'failure_message' => null,
            ]);

            Log::channel($config->logChannel)->info($config->logEventPrefix.'.cancelled', [
                $config->logContextKey => $import->getKey(),
            ]);

            return $import->refresh();
        });
    }

    public function delete(ImportRecord $import, ImportLifecycleConfigDTO $config): void
    {
        $path = null;

        DB::transaction(function () use ($import, $config, &$path): void {
            /** @var ImportRecord $import */
            $import = $import->newQuery()->lockForUpdate()->where('id', $import->getKey())->firstOrFail();

            if ($import->status === ImportStatusEnum::Processing) {
                abort(409, __($config->translationNamespace.'.errors.cancel_before_delete'));
            }

            $this->ensureNothingImported($import, $config, 'cannot_delete_imported');

            $path = $import->file_path;
            $import->delete();

            Log::channel($config->logChannel)->info($config->logEventPrefix.'.deleted', [
                $config->logContextKey => $import->getKey(),
            ]);
        });

        if ($path !== null && ! Storage::disk($config->disk)->delete($path)) {
            Log::channel($config->logChannel)->warning($config->logEventPrefix.'.file_cleanup_failed', [
                'path' => $path,
            ]);
        }
    }

    private function ensureNothingImported(
        ImportRecord $import,
        ImportLifecycleConfigDTO $config,
        string $error,
    ): void {
        if ($import->hasImportedOutput()) {
            abort(409, __($config->translationNamespace.'.errors.'.$error));
        }
    }
}
