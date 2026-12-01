<?php

namespace App\Http\Controllers;

use App\DTOs\ImportLifecycleConfigDTO;
use App\DTOs\Queries\SortingDTO;
use App\DTOs\Queries\UserImportListQueryDTO;
use App\DTOs\Queries\UserImportRowListQueryDTO;
use App\Enums\ImportRowStatusEnum;
use App\Enums\UserImportFailureEnum;
use App\Exceptions\UserImportFileException;
use App\Http\Requests\IndexUserImportRequest;
use App\Http\Requests\IndexUserImportRowsRequest;
use App\Http\Requests\RetryUserImportRequest;
use App\Http\Requests\StartUserImportRequest;
use App\Http\Requests\StoreUserImportRequest;
use App\Http\Requests\UpdateUserImportRowRequest;
use App\Http\Resources\UserImportResource;
use App\Http\Resources\UserImportRowResource;
use App\Jobs\PrepareUserImportJob;
use App\Models\UserImport;
use App\Models\UserImportRow;
use App\Services\ActiveLibraryService;
use App\Services\AuthorizationService;
use App\Services\DatabaseExceptionService;
use App\Services\ExcelImports\ExcelImportReader;
use App\Services\Imports\ImportCounterService;
use App\Services\Imports\ImportLifecycleService;
use App\Services\Imports\ImportPreparationRetryService;
use App\Services\Queries\UserImportQueryService;
use App\Services\Queries\UserImportRowQueryService;
use App\Services\SchoolYearService;
use App\Services\UserImports\UserImportMapper;
use App\Services\UserImports\UserImportRetryService;
use App\Services\UserImports\UserImportRowEditService;
use App\Services\UserImports\UserImportStartService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Exception\OpenSpoutException;
use RuntimeException;
use Throwable;

class UserImportsController extends Controller
{
    public function index(
        IndexUserImportRequest $request,
        ActiveLibraryService $activeLibrary,
        AuthorizationService $auth,
        UserImportQueryService $queryService,
    ): AnonymousResourceCollection {
        $library = $activeLibrary->requireActiveLibrary($request->user());
        $data = $request->validated();
        $dto = new UserImportListQueryDTO(
            new SortingDTO($data['sort'] ?? null, $data['direction'] ?? null),
            (int) ($data['per_page'] ?? 25),
        );

        return UserImportResource::collection(
            $queryService->build($dto, $library)->paginate($dto->perPage)->withQueryString()
        )->additional(['permissions' => $auth->collectionPermissions($request->user(), UserImport::class)]);
    }

    public function store(
        StoreUserImportRequest $request,
        ActiveLibraryService $activeLibrary,
        SchoolYearService $schoolYears,
        ExcelImportReader $reader,
        UserImportMapper $mapper,
        DatabaseExceptionService $databaseErrors,
    ): JsonResponse {
        $library = $activeLibrary->requireActiveLibrary($request->user());
        $schoolYear = $schoolYears->requireActive();
        $file = $request->file('file');

        try {
            $header = $reader->header($file->getPathname(), $mapper, (int) config('user_imports.header_scan_rows'))
                ?? throw new UserImportFileException(UserImportFailureEnum::MissingColumns);
        } catch (UserImportFileException|OpenSpoutException $e) {
            throw ValidationException::withMessages([
                'file' => $e instanceof UserImportFileException
                    ? $e->getMessage() : UserImportFailureEnum::FileUnreadable->getLabel(),
            ]);
        }

        $disk = Storage::disk(config('user_imports.disk'));
        $path = $file->store((string) $library->id, config('user_imports.disk'));

        if ($path === false) {
            throw new RuntimeException('Unable to store the user import file.');
        }

        try {
            $import = DB::transaction(fn () => UserImport::create([
                'library_id' => $library->id,
                'school_year_id' => $schoolYear->id,
                'user_id' => $request->user()->id,
                'original_filename' => $file->getClientOriginalName(),
                'file_path' => $path,
                'file_size' => $file->getSize(),
                'sheet_name' => $header->sheetName,
                'headers' => $header->headers,
                'column_map' => $header->columnMap,
            ]));
        } catch (Throwable $e) {
            if (! $disk->delete($path)) {
                Log::channel(config('user_imports.log_channel'))->error(
                    'user_import.upload_cleanup_failed',
                    ['path' => $path],
                );
            }

            if ($e instanceof QueryException && $databaseErrors->isUniqueViolation($e)
                && str_contains($e->errorInfo[2] ?? '', 'unique constraint "user_imports_one_active_per_library"')) {
                abort(409, __('user_imports.errors.active_import'));
            }

            throw $e;
        }

        PrepareUserImportJob::dispatch($import->id)->afterCommit();

        return (new UserImportResource($import->refresh()->load(['library', 'user', 'schoolYear'])))
            ->response()->setStatusCode(201);
    }

    public function show(
        Request $request,
        UserImport $userImport,
        ActiveLibraryService $activeLibrary,
        ImportCounterService $counters,
    ): UserImportResource {
        $this->ensureActiveLibraryScope($request, $userImport, $activeLibrary);
        $counters->update($userImport);

        return new UserImportResource($userImport->refresh()->load(['library', 'user', 'schoolYear']));
    }

    public function rows(
        IndexUserImportRowsRequest $request,
        UserImport $userImport,
        ActiveLibraryService $activeLibrary,
        UserImportRowQueryService $queryService,
    ): AnonymousResourceCollection {
        $this->ensureActiveLibraryScope($request, $userImport, $activeLibrary);
        $dto = $request->toQueryDTO();
        $query = $queryService->build($dto, $userImport);
        $counts = $queryService->matchingCounts($query);

        return UserImportRowResource::collection(
            $query->paginate($dto->perPage)->withQueryString()
        )->additional(['meta' => $counts]);
    }

    public function start(
        StartUserImportRequest $request,
        UserImport $userImport,
        ActiveLibraryService $activeLibrary,
        UserImportStartService $starter,
    ): JsonResponse {
        $this->ensureActiveLibraryScope($request, $userImport, $activeLibrary);
        $data = $request->validated();
        $selected = isset($data['all_matching'])
            ? $starter->startMatching($userImport, $this->rowFilters($data['filters']))
            : $starter->start($userImport, $data['row_ids']);

        return response()->json(['data' => ['id' => $userImport->id, 'selected_rows' => $selected]], 202);
    }

    public function retry(
        RetryUserImportRequest $request,
        UserImport $userImport,
        ActiveLibraryService $activeLibrary,
        UserImportRetryService $retry,
    ): JsonResponse {
        $this->ensureActiveLibraryScope($request, $userImport, $activeLibrary);
        $data = $request->validated();
        $selected = isset($data['all_matching'])
            ? $retry->retryMatching($userImport, $this->rowFilters($data['filters']))
            : $retry->retry($userImport, $data['row_ids']);

        return response()->json(['data' => ['id' => $userImport->id, 'selected_rows' => $selected]], 202);
    }

    public function retryPreparation(
        Request $request,
        UserImport $userImport,
        ActiveLibraryService $activeLibrary,
        ImportPreparationRetryService $retry,
    ): UserImportResource {
        $this->ensureActiveLibraryScope($request, $userImport, $activeLibrary);

        return new UserImportResource(
            $retry->retry($userImport, PrepareUserImportJob::class)->load(['library', 'user', 'schoolYear'])
        );
    }

    public function updateRow(
        UpdateUserImportRowRequest $request,
        UserImport $userImport,
        UserImportRow $row,
        ActiveLibraryService $activeLibrary,
        UserImportRowEditService $editor,
    ): UserImportRowResource {
        $this->ensureActiveLibraryScope($request, $userImport, $activeLibrary);
        abort_unless($row->user_import_id === $userImport->id, 404);
        $data = $request->validated();

        return new UserImportRowResource(
            $editor->update($userImport, $row->id, (int) $data['input_version'], $data['changes'])
        );
    }

    public function cancel(
        Request $request,
        UserImport $userImport,
        ActiveLibraryService $activeLibrary,
        ImportLifecycleService $lifecycle,
    ): UserImportResource {
        $this->ensureActiveLibraryScope($request, $userImport, $activeLibrary);

        return new UserImportResource(
            $lifecycle->cancel($userImport, $this->lifecycleConfig())->load(['library', 'user', 'schoolYear'])
        );
    }

    public function destroy(
        Request $request,
        UserImport $userImport,
        ActiveLibraryService $activeLibrary,
        ImportLifecycleService $lifecycle,
    ): JsonResponse {
        $this->ensureActiveLibraryScope($request, $userImport, $activeLibrary);
        $lifecycle->delete($userImport, $this->lifecycleConfig());

        return response()->json(status: 204);
    }

    private function lifecycleConfig(): ImportLifecycleConfigDTO
    {
        return new ImportLifecycleConfigDTO(
            (string) config('user_imports.disk'),
            (string) config('user_imports.log_channel'),
            'user_imports',
            'user_import',
            'user_import_id',
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function rowFilters(array $filters): UserImportRowListQueryDTO
    {
        return new UserImportRowListQueryDTO(
            new SortingDTO,
            isset($filters['status']) ? ImportRowStatusEnum::from($filters['status']) : null,
            isset($filters['failure_code']) ? UserImportFailureEnum::from($filters['failure_code']) : null,
            $filters['search'] ?? null,
            200,
        );
    }

    private function ensureActiveLibraryScope(
        Request $request,
        UserImport $userImport,
        ActiveLibraryService $activeLibrary,
    ): void {
        $library = $activeLibrary->requireActiveLibrary($request->user());
        abort_unless($userImport->library_id === $library->id, 404);
    }
}
