<?php

namespace App\Http\Controllers;

use App\Enums\RevisionReportStatus;
use App\Http\Requests\IndexRevisionReportRequest;
use App\Http\Requests\RevisionReportRequest;
use App\Http\Resources\RevisionReportResource;
use App\Jobs\GenerateRevisionReportPdf;
use App\Models\RevisionReport;
use App\Services\ActiveLibraryService;
use App\Services\AuthorizationService;
use App\Services\Queries\RevisionReportListQueryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RevisionReportsController extends Controller
{
    /**
     * @return AnonymousResourceCollection<int, RevisionReportResource>
     */
    public function index(
        IndexRevisionReportRequest $request,
        AuthorizationService $auth,
        ActiveLibraryService $activeLibrary,
        RevisionReportListQueryService $reports,
    ): AnonymousResourceCollection {
        $user = $request->user();
        $library = $activeLibrary->requireActiveLibrary($user);
        $dto = $request->toQueryDTO();

        $permissions = $auth->collectionPermissions($user, RevisionReport::class);

        return RevisionReportResource::collection(
            $reports->build($dto, $library)->paginate($dto->perPage)->withQueryString()
        )->additional(['permissions' => $permissions]);
    }

    public function store(
        RevisionReportRequest $request,
        ActiveLibraryService $activeLibrary,
    ): JsonResponse {
        $user = $request->user();
        $library = $activeLibrary->requireActiveLibrary($user);

        $report = RevisionReport::create([
            'library_id' => $library->id,
            'user_id' => $user->id,
            'status' => RevisionReportStatus::Pending,
            'from_date' => $request->validated('from'),
            'to_date' => $request->validated('to'),
            'locale' => app()->getLocale(),
        ]);

        GenerateRevisionReportPdf::dispatch($report);

        return (new RevisionReportResource($report->load(['library', 'user'])))
            ->response()
            ->setStatusCode(201);
    }

    public function download(RevisionReport $revisionReport): StreamedResponse|JsonResponse
    {
        if ($revisionReport->status !== RevisionReportStatus::Completed || $revisionReport->file_path === null) {
            return response()->json(['message' => __('revision.errors.not_ready')], 409);
        }

        $disk = Storage::disk('inventory');

        if (! $disk->exists($revisionReport->file_path)) {
            return response()->json(['message' => __('revision.errors.file_missing')], 404);
        }

        $filename = sprintf(
            'zapisnik-o-reviziji-%s-%s-%d.pdf',
            $revisionReport->from_date?->format('Ymd') ?? '',
            $revisionReport->to_date?->format('Ymd') ?? '',
            $revisionReport->id,
        );

        return $disk->download($revisionReport->file_path, $filename);
    }

    public function destroy(RevisionReport $revisionReport): JsonResponse
    {
        $disk = Storage::disk('inventory');

        if ($revisionReport->file_path !== null && $disk->exists($revisionReport->file_path)) {
            $disk->delete($revisionReport->file_path);
        }

        $revisionReport->delete();

        return response()->json(status: 204);
    }
}
