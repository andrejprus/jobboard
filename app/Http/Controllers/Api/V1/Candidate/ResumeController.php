<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use App\Http\Requests\Candidate\ResumeDocumentRequest;
use App\Http\Resources\Candidate\ResumeResource;
use App\Models\Candidate\Resume;
use App\Support\Candidates\CandidateActivity;
use App\Support\Candidates\ResumeDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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

            return Resume::query()->create([
                'user_id' => $userId,
                'title' => $data['title'],
                'language' => $data['language'],
                'visibility' => $data['visibility'] ?? 'private',
                'is_primary' => ! Resume::query()->where('user_id', $userId)->exists(),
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
            'title' => 'sometimes|required|string|max:120',
            'language' => ['sometimes', 'required', 'string', 'max:16', 'regex:/^[a-zA-Z]{2,3}([_-][a-zA-Z]{2,4})?$/'],
            'visibility' => 'sometimes|required|in:private,applications,shared',
            'is_primary' => 'sometimes|boolean',
        ]);

        DB::transaction(function () use ($resume, $data) {
            if (! empty($data['is_primary'])) {
                Resume::query()->where('user_id', $resume->user_id)->whereKeyNot($resume->id)->where('is_primary', true)->update(['is_primary' => false]);
            }

            if (isset($data['visibility']) && $data['visibility'] !== 'shared') {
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
                'title' => mb_substr($original->title, 0, 110).' (copy)',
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
        }, attempts: 3);

        return response()->noContent();
    }

    public function download(Request $request, int $id, int $version): StreamedResponse
    {
        $document = $this->owned($request, $id)->versions()->findOrFail($version);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($document->path), 404);

        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        if ($request->boolean('preview') && in_array($document->format, ['html', 'pdf'], true)) {
            return $disk->response($document->path, $document->safeFilename(), $headers + [
                'Content-Type' => $document->format === 'html' ? 'text/html; charset=UTF-8' : 'application/pdf',
                'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'; sandbox",
                'Referrer-Policy' => 'no-referrer',
            ]);
        }

        return $disk->download($document->path, $document->safeFilename(), $headers + ['Content-Type' => 'application/octet-stream']);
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
        return Resume::query()->where('user_id', $request->user()->id)->findOrFail($id);
    }

    private function response(Resume $resume, int $status = 200): JsonResponse
    {
        return (new ResumeResource($resume->load(['versions', 'grants.company:id,name'])))->response()->setStatusCode($status);
    }
}
