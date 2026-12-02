<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBookCopyConfirmationRequest;
use App\Http\Resources\BookCopyConfirmationResource;
use App\Models\BookCopy;
use App\Models\BookCopyConfirmation;
use App\Services\BookCopyConfirmationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BookCopyConfirmationsController extends Controller
{
    /**
     * @return AnonymousResourceCollection<int, BookCopyConfirmationResource>
     */
    public function index(BookCopy $bookCopy, BookCopyConfirmationService $confirmations): AnonymousResourceCollection
    {
        return BookCopyConfirmationResource::collection($confirmations->forCopy($bookCopy));
    }

    public function store(
        StoreBookCopyConfirmationRequest $request,
        BookCopy $bookCopy,
        BookCopyConfirmationService $confirmations,
    ): JsonResponse {
        $confirmation = $confirmations->confirm(
            $bookCopy,
            $request->validated('confirmed_on'),
            $request->user(),
        );

        return (new BookCopyConfirmationResource($confirmation->load('createdBy')))
            ->response()
            ->setStatusCode(201);
    }

    public function destroy(
        Request $request,
        BookCopy $bookCopy,
        BookCopyConfirmation $confirmation,
        BookCopyConfirmationService $confirmations,
    ): JsonResponse {
        $confirmations->delete($bookCopy, $confirmation, $request->user());

        return response()->json(status: 204);
    }
}
