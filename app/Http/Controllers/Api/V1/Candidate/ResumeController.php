<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use App\Http\Requests\Candidate\ResumeDocumentRequest;
use App\Http\Resources\Candidate\ResumeResource;
use App\Models\Candidate\Resume;
use App\Models\Candidate\ResumeVersion;
use App\Support\Cabinets\ApplicationDocuments;
use App\Support\Candidates\CandidateActivity;
use App\Support\Candidates\ResumeDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ResumeController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $resumes = Resume::query()->where('user_id', $request->user()->id)
            ->with(['versions', 'grants.company:id,name'])->orderByDesc('is_primary')->latest('updated_at')->orderByDesc('id')->get();
        CandidateActivity::attachResumeHistory($request->user(), $resumes);

        return ResumeResource::collection($resumes);
    }

    public function store(ResumeDocumentRequest $request): JsonResponse
    {
        $data = $request->validated();
        $document = ResumeDocument::persist($data);

        $resume = $this->persistVersion($document, function () use ($request, $data) {
            $userId = $request->user()->id;
            if ($data['is_default'] ?? false) {
                Resume::query()->where('user_id', $userId)->where('is_primary', true)->update(['is_primary' => false]);
            }

            return Resume::query()->create([
                'user_id' => $userId,
                'title' => $data['title'],
                'language' => $data['language'],
                'visibility' => Resume::canonicalVisibility($data['visibility'] ?? 'private'),
                'is_primary' => ($data['is_default'] ?? false) || ! Resume::query()->where('user_id', $userId)->exists(),
            ]);
        });

        return $this->response($resume, 201);
    }

    public function version(ResumeDocumentRequest $request, int $id): JsonResponse
    {
        $resume = $this->owned($request, $id);
        $document = ResumeDocument::persist($request->validated());
        $updated = $this->persistVersion($document, fn () => $this->owned($request, $resume->id));

        return $this->response($updated, 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $resume = $this->owned($request, $id);
        $data = $request->validate([
            'title' => 'sometimes|required|string|max:150',
            'language' => ['sometimes', 'required', 'string', 'max:16', 'regex:/^[a-zA-Z]{2,3}([_-][a-zA-Z]{2,4})?$/'],
            'visibility' => ['sometimes', 'required', Rule::in(Resume::ACCEPTED_VISIBILITIES)],
            'is_primary' => 'sometimes|boolean',
            'is_default' => 'sometimes|boolean',
        ]);
        if (array_key_exists('is_default', $data)) {
            $data['is_primary'] = $data['is_default'];
            unset($data['is_default']);
        }
        if (isset($data['visibility'])) {
            $data['visibility'] = Resume::canonicalVisibility($data['visibility']);
        }

        DB::transaction(function () use ($resume, $data) {
            if (! empty($data['is_primary'])) {
                Resume::query()->where('user_id', $resume->user_id)->whereKeyNot($resume->id)->where('is_primary', true)->update(['is_primary' => false]);
            }

            if (isset($data['visibility']) && ! in_array($data['visibility'], Resume::DISCOVERABLE, true)) {
                $resume->grants()->delete();
            }
            $resume->update($data);
        }, attempts: 3);

        return $this->response($resume);
    }

    public function duplicate(Request $request, int $id): JsonResponse
    {
        $original = $this->owned($request, $id);
        $copy = DB::transaction(function () use ($original) {
            $copy = Resume::query()->create([
                'user_id' => $original->user_id,
                'title' => mb_substr($original->title, 0, 143).' (copy)',
                'language' => $original->language,
                'visibility' => 'private',
            ]);
            $copy->versions()->create([
                ...$original->versions()->firstOrFail()->only(['path', 'original_name', 'size_bytes', 'format', 'content', 'template']),
                'version' => 1,
            ]);

            return $copy;
        }, attempts: 3);

        return $this->response($copy, 201);
    }

    public function destroy(Request $request, int $id): Response
    {
        $resume = $this->owned($request, $id);
        DB::transaction(function () use ($resume) {
            $resume->grants()->delete();
            $resume->delete();
            if ($resume->is_primary) {
                Resume::query()->where('user_id', $resume->user_id)->latest('updated_at')->orderByDesc('id')
                    ->first()?->update(['is_primary' => true]);
            }
        }, attempts: 3);

        return response()->noContent();
    }

    public function download(Request $request, int $id, int $version): Response|StreamedResponse
    {
        $document = $this->owned($request, $id)->versions()->findOrFail($version);
        return self::documentResponse($document, $request->boolean('preview'));
    }

    public static function documentResponse(ResumeVersion $document, bool $preview): Response|StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless(ApplicationDocuments::isResumePath($document->path) && $disk->exists($document->path), 404);
        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        if ($preview) {
            $previewHeaders = $headers + [
                'Content-Type' => $document->format === 'pdf' ? 'application/pdf' : 'text/html; charset=UTF-8',
                'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'; sandbox",
                'Referrer-Policy' => 'no-referrer',
            ];
            if ($document->format === 'docx') {
                $html = ResumeDocument::docxPreview($disk->path($document->path));
                abort_if($html === null, 422, 'The document preview is unavailable.');

                return response($html, 200, $previewHeaders);
            }
            if (in_array($document->format, ['html', 'pdf'], true)) {
                return $disk->response($document->path, $document->safeFilename(), $previewHeaders);
            }
        }

        return $disk->download($document->path, $document->safeFilename(), $headers + ['Content-Type' => 'application/octet-stream']);
    }

    public function exportPdf(Request $request, int $id, int $version): Response
    {
        $document = $this->owned($request, $id)->versions()->findOrFail($version);
        abort_unless(is_array($document->content) && $document->template !== null, 404);

        return response(ResumeDocument::toPdf($document->content, $document->template), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="resume.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function persistVersion(array $document, callable $prepareResume): Resume
    {
        try {
            return DB::transaction(function () use ($document, $prepareResume) {
                $resume = $prepareResume();
                $resume->versions()->create([...$document, 'version' => (int) $resume->versions()->max('version') + 1]);
                $resume->touch();

                return $resume;
            }, attempts: 3);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($document['path']);
            throw $exception;
        }
    }

    private function owned(Request $request, int $id): Resume
    {
        $resume = Resume::query()->where('user_id', $request->user()->id)->findOrFail($id);
        Gate::authorize('manage', $resume);

        return $resume;
    }

    private function response(Resume $resume, int $status = 200): JsonResponse
    {
        return (new ResumeResource($resume->load(['versions', 'grants.company:id,name'])))->response()->setStatusCode($status);
    }
}
