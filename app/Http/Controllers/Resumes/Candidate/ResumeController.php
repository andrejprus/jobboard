<?php

namespace App\Http\Controllers\Resumes\Candidate;

use App\Actions\Resumes\AddResumeVersion;
use App\Actions\Resumes\DuplicateResume;
use App\Actions\Resumes\ExportResumePdf;
use App\Actions\Resumes\PreviewResumePdf;
use App\Actions\Resumes\RemoveResume;
use App\Actions\Resumes\UpdateResume;
use App\Actions\Resumes\UploadResume;
use App\Data\Resumes\ResumeUploadData;
use App\Enums\Resumes\ResumeTemplate;
use App\Http\Requests\Resumes\ResumeAccessHistoryRequest;
use App\Http\Requests\Resumes\ResumeDocumentRequest;
use App\Http\Requests\Resumes\ResumeDraftPreviewRequest;
use App\Http\Requests\Resumes\ResumePreviewRequest;
use App\Http\Requests\Resumes\StoreResumeRequest;
use App\Http\Requests\Resumes\UpdateResumeRequest;
use App\Http\Requests\Support\PageRequest;
use App\Http\Resources\Resumes\Candidate\ResumeAccessHistoryResource;
use App\Http\Resources\Resumes\Candidate\ResumeFileResponse;
use App\Http\Resources\Resumes\Candidate\ResumeResource;
use App\Models\Resumes\Resume;
use App\Queries\Resumes\CandidateResumes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResumeController
{
    public function __construct(private readonly CandidateResumes $resumes) {}

    public function index(PageRequest $request): AnonymousResourceCollection
    {
        $page = $this->resumes->page($request->user(), $request->pageNumber());

        return ResumeResource::collection(! $request->safe()->has('page') && $page->lastPage() === 1 ? $page->getCollection() : $page);
    }

    public function store(StoreResumeRequest $request, UploadResume $upload): JsonResponse
    {
        $resume = $upload($request->user(), ResumeUploadData::fromValidated($request->validated()), $request->document(), $request->validated('idempotency_key'));

        return (new ResumeResource($this->resumes->withDetails($resume)))->response()->setStatusCode(201);
    }

    public function preview(ResumeDraftPreviewRequest $request, PreviewResumePdf $preview, ResumeFileResponse $files): Response
    {
        $data = $request->validated();

        return $files->exportPdf($preview($request->documentContent(), ResumeTemplate::from($data['template']), $data['language']), inline: true);
    }

    public function version(ResumeDocumentRequest $request, int $id, AddResumeVersion $addVersion): JsonResponse
    {
        $resume = $addVersion($request->user(), $this->owned($request, $id), $request->document(), $request->validated('idempotency_key'));

        return (new ResumeResource($this->resumes->withDetails($resume)))->response()->setStatusCode(201);
    }

    public function update(UpdateResumeRequest $request, UpdateResume $update): ResumeResource
    {
        $resume = $update($request->resume(), $request->changes());

        return new ResumeResource($this->resumes->withDetails($resume));
    }

    public function duplicate(Request $request, int $id, DuplicateResume $duplicate): JsonResponse
    {
        $copy = $duplicate($this->owned($request, $id));

        return (new ResumeResource($this->resumes->withDetails($copy)))->response()->setStatusCode(201);
    }

    public function destroy(Request $request, int $id, RemoveResume $remove): Response
    {
        $remove($this->owned($request, $id));

        return response()->noContent();
    }

    public function download(ResumePreviewRequest $request, int $id, int $version, ResumeFileResponse $files): Response|StreamedResponse
    {
        return $files->download($this->resumes->version($this->owned($request, $id), $version), $request->preview());
    }

    public function accessHistory(ResumeAccessHistoryRequest $request, int $id, int $version): ResumeAccessHistoryResource
    {
        $document = $this->resumes->version($this->owned($request, $id), $version);

        return new ResumeAccessHistoryResource($this->resumes->accessHistory($request->user(), $document, $request->validated('cursor')));
    }

    public function exportPdf(Request $request, int $id, int $version, ExportResumePdf $export, ResumeFileResponse $files): Response
    {
        $document = $this->resumes->version($this->owned($request, $id), $version);

        return $files->exportPdf($export($document));
    }

    private function owned(Request $request, int $id): Resume
    {
        $resume = $this->resumes->owned($request->user()->id, $id);
        Gate::authorize('manage', $resume);

        return $resume;
    }
}
