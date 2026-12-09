<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use App\Http\Resources\Candidate\ProfileEntryResource;
use App\Models\Candidate\ProfileEntry;
use App\Support\Candidates\ProfileSchema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProfileEntryController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate(['type' => ['nullable', Rule::in(ProfileSchema::ENTRY_TYPES)]]);
        $entries = ProfileEntry::query()->where('user_id', $request->user()->id)
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->orderByDesc('data->current')->orderByDesc('data->starts_at')->latest('id')
            ->paginate(25)->withQueryString();

        return ProfileEntryResource::collection($entries);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate(['type' => ['required', Rule::in(ProfileSchema::ENTRY_TYPES)], 'data' => 'required|array']);
        $entry = new ProfileEntry(['type' => $input['type'], 'user_id' => $request->user()->id]);
        $this->saveEntry($entry, $input['data']);

        return (new ProfileEntryResource($entry))->response()->setStatusCode(201);
    }

    public function update(Request $request, int $id): ProfileEntryResource
    {
        $entry = $this->owned($request, $id);
        $input = $request->validate(['data' => 'required|array']);
        $this->saveEntry($entry, $input['data']);

        return new ProfileEntryResource($entry);
    }

    public function destroy(Request $request, int $id): Response
    {
        $entry = $this->owned($request, $id);
        $path = $entry->data['document_path'] ?? null;
        $entry->delete();
        if ($path) {
            Storage::disk('local')->delete($path);
        }

        return response()->noContent();
    }

    public function document(Request $request, int $id): StreamedResponse
    {
        $entry = $this->owned($request, $id);
        $path = $entry->data['document_path'] ?? null;
        $disk = Storage::disk('local');
        abort_unless($path && $disk->exists($path), 404);

        return $disk->download($path, $entry->data['document_name'], ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function saveEntry(ProfileEntry $entry, array $input): void
    {
        $oldPath = $entry->data['document_path'] ?? null;
        $newPath = null;
        $data = Validator::make(array_replace($entry->data ?? [], $input), ProfileSchema::entryRules($entry->type))->validate();
        $file = Arr::pull($data, 'document');

        if ($file) {
            $newPath = $file->store('career-certificates', 'local');
            abort_unless($newPath, 500, 'The certificate could not be stored.');
            $data['document_path'] = $newPath;
            $data['document_name'] = basename($file->getClientOriginalName());
        } elseif ($oldPath) {
            $data['document_path'] = $oldPath;
            $data['document_name'] = $entry->data['document_name'];
        }

        if ($entry->type === 'work' && ($data['current'] ?? false)) {
            $data['ends_at'] = null;
        }

        try {
            $entry->data = $data;
            $entry->save();
        } catch (Throwable $exception) {
            if ($newPath) {
                Storage::disk('local')->delete($newPath);
            }
            throw $exception;
        }

        if ($oldPath && $newPath) {
            Storage::disk('local')->delete($oldPath);
        }
    }

    private function owned(Request $request, int $id): ProfileEntry
    {
        return ProfileEntry::query()->where('user_id', $request->user()->id)->findOrFail($id);
    }
}
