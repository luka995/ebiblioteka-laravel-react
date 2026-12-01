<?php

namespace App\Services\UserImports;

use App\DTOs\UserImportResolutionDTO;
use App\Enums\ImportFailureStageEnum;
use App\Enums\ImportRowStatusEnum;
use App\Enums\ImportStatusEnum;
use App\Enums\UserImportFailureEnum;
use App\Exceptions\ImportLeaseLostException;
use App\Exceptions\UserImportRowFailureException;
use App\Models\UserImport;
use App\Models\UserImportRow;
use App\Services\DatabaseExceptionService;
use App\Services\Imports\ImportCounterService;
use App\Services\Imports\ImportLeaseService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Throwable;

class UserImportRowProcessor
{
    public function __construct(
        private readonly ImportLeaseService $leases,
        private readonly UserImportUserResolver $users,
        private readonly UserImportClassResolver $classes,
        private readonly UserImportTagResolver $tags,
        private readonly ImportCounterService $counters,
        private readonly DatabaseExceptionService $databaseErrors,
    ) {}

    public function process(int $importId, int $rowId, string $token): void
    {
        $row = $this->leases->run(
            UserImport::class,
            $importId,
            $token,
            ImportStatusEnum::Processing,
            function (UserImport $import) use ($rowId): ?UserImportRow {
                $row = $import->rows()->whereKey($rowId)->lockForUpdate()->first();

                if ($row === null || $row->status !== ImportRowStatusEnum::Pending
                    || $row->processing_requested_at === null) {
                    Log::channel(config('user_imports.log_channel'))->info(
                        'user_import.row_skipped',
                        ['user_import_id' => $import->id, 'row_id' => $rowId],
                    );

                    return null;
                }

                $row->update([
                    'status' => ImportRowStatusEnum::Processing,
                    'attempts' => $row->attempts + 1,
                    'failure_stage' => null,
                    'failure_code' => null,
                    'failure_message' => null,
                    'resolved_payload' => null,
                    'field_sources' => null,
                    'processed_at' => null,
                ]);
                $this->counters->rowStarted($import);

                return $row;
            },
        );

        if ($row === null) {
            return;
        }

        $resolution = null;

        try {
            $input = $this->users->input($row);
            $resolution = $this->users->resolve($row, $input);

            $this->leases->run(
                UserImport::class,
                $importId,
                $token,
                ImportStatusEnum::Processing,
                function (UserImport $import) use ($row, $resolution): void {
                    $current = $import->rows()->whereKey($row->id)->lockForUpdate()->firstOrFail();

                    if ($current->status !== ImportRowStatusEnum::Processing
                        || $current->input_version !== $row->input_version) {
                        throw new ImportLeaseLostException('The user import row changed while resolving its data.');
                    }

                    $result = $this->users->persist($import, $resolution);
                    $class = $this->classes->findOrCreate($import, $resolution->payload['class'] ?? null);
                    $this->classes->assign($import, $result->user, $class);
                    $tagNames = $this->tags->sync($import, $result->user, $resolution->payload['tags'] ?? []);

                    $sources = $resolution->sources;
                    $sources['user'] = $result->created ? 'created' : 'existing';
                    $sources['bar_code'] = $result->barcodeSource;
                    $sources['membership'] = $result->membershipSource;
                    $sources['class'] = $class === null ? 'none' : 'assigned';
                    $sources['tags'] = $tagNames === [] ? 'none' : 'attached';

                    $payload = [
                        'user_id' => $result->user->id,
                        'first_name' => $result->user->first_name,
                        'last_name' => $result->user->last_name,
                        'username' => $result->user->username,
                        'email' => $result->user->email,
                        'jmbg' => $result->user->jmbg,
                        'address' => $result->user->address,
                        'city' => $result->user->city,
                        'post_code' => $result->user->post_code,
                        'class' => $class?->name,
                        'class_id' => $class?->id,
                        'tags' => $tagNames,
                        'bar_code' => $result->user->bar_code,
                        'created' => $result->created,
                        'membership' => $result->membershipSource,
                    ];

                    $current->update([
                        'status' => ImportRowStatusEnum::Imported,
                        'failure_stage' => null,
                        'failure_code' => null,
                        'failure_message' => null,
                        'user_id' => $result->user->id,
                        'class_id' => $class?->id,
                        'bar_code' => $result->user->bar_code,
                        'resolved_payload' => $payload,
                        'field_sources' => $sources,
                        'completed_attempts' => $current->completed_attempts + 1,
                        'processing_requested_at' => null,
                        'processed_at' => now(),
                    ]);
                    $this->counters->rowImported($import);
                },
            );
        } catch (ImportLeaseLostException $exception) {
            $this->forgetRolledBackCaches();

            throw $exception;
        } catch (Throwable $exception) {
            $this->forgetRolledBackCaches();
            $failure = $this->failure($exception);
            Log::channel(config('user_imports.log_channel'))->log(
                $failure->failure === UserImportFailureEnum::UnexpectedError ? 'error' : 'warning',
                'user_import.row_failed',
                [
                    'user_import_id' => $importId,
                    'row_id' => $rowId,
                    'failure_code' => $failure->failure->value,
                    'exception' => $exception::class,
                ],
            );
            $this->fail($importId, $rowId, $token, $failure, $resolution);
        }
    }

    private function failure(Throwable $exception): UserImportRowFailureException
    {
        if ($exception instanceof UserImportRowFailureException) {
            return $exception;
        }

        if ($exception instanceof QueryException && $this->databaseErrors->isUniqueViolation($exception)) {
            $message = $exception->errorInfo[2] ?? '';

            foreach ([
                'users_email_unique' => UserImportFailureEnum::DuplicateEmail,
                'users_username_unique' => UserImportFailureEnum::DuplicateUsername,
                'users_bar_code_unique' => UserImportFailureEnum::BarcodeGenerationFailed,
                'library_user_pkey' => UserImportFailureEnum::MembershipFailed,
                'tags_library_id_name_unique' => UserImportFailureEnum::TagCreationFailed,
                'classes_library_year_name_unique' => UserImportFailureEnum::ClassCreationFailed,
            ] as $constraint => $failure) {
                if (str_contains($message, 'unique constraint "'.$constraint.'"')) {
                    return new UserImportRowFailureException($failure);
                }
            }
        }

        return new UserImportRowFailureException(UserImportFailureEnum::UnexpectedError);
    }

    private function fail(
        int $importId,
        int $rowId,
        string $token,
        UserImportRowFailureException $failure,
        ?UserImportResolutionDTO $resolution,
    ): void {
        $this->leases->run(
            UserImport::class,
            $importId,
            $token,
            ImportStatusEnum::Processing,
            function (UserImport $import) use ($rowId, $failure, $resolution): void {
                $row = $import->rows()->whereKey($rowId)->lockForUpdate()->firstOrFail();

                if ($row->status !== ImportRowStatusEnum::Processing) {
                    throw new ImportLeaseLostException('The user import row is no longer processing.');
                }

                $field = $failure->field;
                $label = $field === null ? null : ($import->headers[$import->column_map[$field] ?? -1] ?? $field);

                $row->update([
                    'status' => ImportRowStatusEnum::Failed,
                    'failure_stage' => ImportFailureStageEnum::Processing,
                    'failure_code' => $failure->failure,
                    'failure_message' => $label === null
                        ? $failure->getMessage()
                        : __('user_imports.errors.invalid_field', ['field' => $label]),
                    'resolved_payload' => $resolution?->payload,
                    'field_sources' => $resolution?->sources,
                    'completed_attempts' => $row->completed_attempts + 1,
                    'processing_requested_at' => null,
                    'processed_at' => now(),
                ]);
                $this->counters->rowFailed($import);
            },
        );
    }

    private function forgetRolledBackCaches(): void
    {
        $this->classes->forgetRolledBackCache();
        $this->tags->forgetRolledBackCache();
    }
}
