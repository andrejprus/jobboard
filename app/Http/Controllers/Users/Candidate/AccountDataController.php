<?php

namespace App\Http\Controllers\Users\Candidate;

use App\Actions\Users\ExportCandidateData;
use App\Actions\Users\RequestAccountData;
use App\Enums\Users\PrivacyRequestKind;
use App\Http\Requests\Support\PageRequest;
use App\Http\Requests\Users\StorePrivacyRequest;
use App\Http\Resources\Users\Candidate\AccountExportResource;
use App\Queries\Users\PrivacyRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountDataController
{
    public function requests(PageRequest $request, PrivacyRequests $privacy): JsonResponse
    {
        $page = $privacy->paginate($request->user()->id, $request->pageNumber());

        return response()->json(['data' => $page->items(), 'meta' => [
            'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(),
        ]]);
    }

    public function create(StorePrivacyRequest $request, RequestAccountData $privacy): JsonResponse
    {
        [$entry, $created] = $privacy->handle($request->user(), PrivacyRequestKind::from($request->validated('kind')));

        return response()->json(['data' => $entry], $created ? 201 : 200);
    }

    public function export(Request $request, int $id, ExportCandidateData $account): StreamedResponse
    {
        $data = (new AccountExportResource($account->handle($request->user(), $id)))->resolve($request);

        return response()->streamJson(
            $data,
            headers: [
                'Content-Disposition' => 'attachment; filename=jobboard-account.json',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ],
            encodingOptions: JSON_UNESCAPED_UNICODE,
        );
    }
}
