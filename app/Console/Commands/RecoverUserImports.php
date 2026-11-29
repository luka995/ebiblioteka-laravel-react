<?php

namespace App\Console\Commands;

use App\Enums\ImportStatusEnum;
use App\Jobs\PrepareUserImportJob;
use App\Models\UserImport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RecoverUserImports extends Command
{
    protected $signature = 'user-imports:recover';

    protected $description = 'Resume interrupted user import preparation after its database lease expires';

    public function handle(): int
    {
        $count = 0;
        $cutoff = now()->subSeconds((int) config('user_imports.recovery_after_seconds'));

        UserImport::where('status', ImportStatusEnum::Pending)
            ->where(fn ($query) => $query->where('lease_expires_at', '<=', now())
                ->orWhere(fn ($query) => $query->whereNull('lease_expires_at')->where('updated_at', '<=', $cutoff)))
            ->select('id')
            ->chunkById(100, function ($imports) use ($cutoff, &$count): void {
                foreach ($imports as $candidate) {
                    $count += DB::transaction(function () use ($candidate, $cutoff): int {
                        $import = UserImport::lockForUpdate()->find($candidate->id);

                        if ($import === null || $import->status !== ImportStatusEnum::Pending
                            || $import->lease_expires_at?->isFuture()
                            || $import->lease_expires_at === null && $import->updated_at->isAfter($cutoff)) {
                            return 0;
                        }

                        $import->forceFill([
                            'processing_token' => null,
                            'lease_expires_at' => null,
                            'updated_at' => now(),
                        ])->save();
                        PrepareUserImportJob::dispatch($import->id)->afterCommit();

                        Log::channel(config('user_imports.log_channel'))->info(
                            'user_import.recovered',
                            ['user_import_id' => $import->id],
                        );

                        return 1;
                    });
                }
            });

        $this->info("Recovered {$count} import(s).");

        return self::SUCCESS;
    }
}
