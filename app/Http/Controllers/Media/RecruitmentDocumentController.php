<?php

namespace App\Http\Controllers\Media;

use App\Actions\Media\Recruitment\DeleteDocument;
use App\Actions\Media\Recruitment\RenameDocument;
use App\Actions\Media\Recruitment\StoreDocument;
use App\Enums\Media\DocumentSubject;
use App\Http\Requests\Media\Recruitment\DocumentRequest;
use App\Http\Requests\Media\Recruitment\RenameDocumentRequest;
use App\Http\Requests\Media\Recruitment\StoreDocumentRequest;
use App\Http\Requests\Support\PageRequest;
use App\Http\Resources\Media\RecruitmentDocumentResource;
use App\Http\Responses\RecruitmentDocumentFile;
use App\Models\Users\User;
use App\Queries\Media\Recruitment\DocumentAccess;
use App\Queries\Media\Recruitment\RecruitmentDocuments;
use App\Services\Media\Recruitment\DocumentScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class RecruitmentDocumentController
{
    public function __construct(private DocumentAccess $access, private RecruitmentDocuments $documents) {}

    public function publicIndex(PageRequest $request, int $owner): JsonResponse
    {
        return $this->page(null, $this->access->published($owner), $request->pageNumber());
    }

    public function publicDownload(int $owner, int $document): StreamedResponse
    {
        $scope = $this->access->published($owner);

        return RecruitmentDocumentFile::download($this->documents->find(null, $scope, $document), $scope);
    }

    public function index(DocumentRequest $request, DocumentSubject $subject, int $owner): JsonResponse
    {
        $scope = $this->access->resolve($request->user(), $subject, $owner, $request->companyId());

        return $this->page($request->user(), $scope, $request->pageNumber());
    }

    public function download(DocumentRequest $request, DocumentSubject $subject, int $owner, int $document): StreamedResponse
    {
        $scope = $this->access->resolve($request->user(), $subject, $owner, $request->companyId());

        return RecruitmentDocumentFile::download($this->documents->find($request->user(), $scope, $document), $scope);
    }

    public function store(StoreDocumentRequest $request, DocumentSubject $subject, int $owner, StoreDocument $store): JsonResponse
    {
        $item = $store->execute($request->user(), $subject, $owner, $request->companyId(), $request->content());

        return (new RecruitmentDocumentResource($item))->response()->setStatusCode(201)->header('Cache-Control', 'private, no-store');
    }

    public function update(RenameDocumentRequest $request, DocumentSubject $subject, int $owner, int $document, RenameDocument $rename): JsonResponse
    {
        $item = $rename->execute($request->user(), $subject, $owner, $request->companyId(), $document, $request->validated('name'));

        return (new RecruitmentDocumentResource($item))->response()->header('Cache-Control', 'private, no-store');
    }

    public function destroy(DocumentRequest $request, DocumentSubject $subject, int $owner, int $document, DeleteDocument $delete): Response
    {
        $delete->execute($request->user(), $subject, $owner, $request->companyId(), $document);

        return response()->noContent();
    }

    private function page(?User $actor, DocumentScope $scope, int $page): JsonResponse
    {
        return RecruitmentDocumentResource::collection($this->documents->page($actor, $scope, $page))
            ->additional(['meta' => ['purposes' => array_column($scope->writable, 'value')]])
            ->response()->header('Cache-Control', 'private, no-store');
    }
}
