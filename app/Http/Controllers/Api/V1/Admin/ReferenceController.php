<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Requests\Admin\AdminFilters;
use App\Http\Resources\Admin\ReferenceEntryResource;
use App\Support\Admin\ReferenceCatalog;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReferenceController
{
    public function kinds(): JsonResponse
    {
        return response()->json(['data' => ReferenceCatalog::KINDS]);
    }

    public function index(AdminFilters $request, ReferenceCatalog $catalog, string $kind): AnonymousResourceCollection
    {
        return ReferenceEntryResource::collection($catalog->entries($kind, includeInactive: true)
            ->paginate($request->pageSize())->withQueryString());
    }

    public function publicIndex(AdminFilters $request, ReferenceCatalog $catalog, string $kind): JsonResponse
    {
        $locale = $request->validated('locale') ?? DB::table('managed_languages')->where('is_default', true)->value('code');
        $filters = $request->validate(['parent_id' => 'nullable|integer|min:1']);
        $entries = $catalog->entries($kind)
            ->when(isset($filters['parent_id']), fn ($query) => $query->where('registry.parent_id', $filters['parent_id']))
            ->paginate($request->pageSize())->withQueryString();
        $entries->through(function ($entry) use ($locale) {
            $labels = json_decode($entry->labels ?? '{}', true, flags: JSON_THROW_ON_ERROR);

            return [
                'id' => (int) $entry->id, 'registry_id' => $entry->registry_id, 'code' => $entry->code, 'name' => $labels[$locale] ?? $entry->name,
                'parent_id' => $entry->parent_id,
            ];
        });

        return response()->json(['data' => $entries->items(), 'meta' => [
            'current_page' => $entries->currentPage(), 'last_page' => $entries->lastPage(), 'total' => $entries->total(),
        ]]);
    }

    public function store(Request $request, ReferenceCatalog $catalog, string $kind, AuditLogger $audit): JsonResponse
    {
        return $this->write($request, $catalog, $kind, null, $audit);
    }

    public function update(Request $request, ReferenceCatalog $catalog, string $kind, int $entry, AuditLogger $audit): JsonResponse
    {
        return $this->write($request, $catalog, $kind, $entry, $audit);
    }

    private function write(Request $request, ReferenceCatalog $catalog, string $kind, ?int $entry, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'name' => ($entry === null ? 'required' : 'sometimes|required').'|string|max:150',
            'code' => ($entry === null ? 'sometimes|regex:/^[a-z0-9][a-z0-9_-]*$/|max:80' : 'prohibited'),
            'labels' => 'sometimes|array|max:30',
            'labels.*' => 'required|string|max:150',
            'description' => 'nullable|string|max:2000',
            'sort_order' => 'sometimes|integer|min:0|max:100000',
            'parent_id' => 'nullable|integer|min:1',
            'active' => 'sometimes|boolean',
        ]);

        foreach (array_keys($data['labels'] ?? []) as $locale) {
            if (! preg_match('/^[a-z]{2,3}(?:-[a-zA-Z]{2,4})?$/', (string) $locale)) {
                throw ValidationException::withMessages(['labels' => ['Localized names must use language codes.']]);
            }
        }

        $record = DB::transaction(function () use ($data, $catalog, $kind, $entry, $audit) {
            $record = $catalog->write($kind, $entry, $data);
            $audit->record($entry === null ? 'reference.created' : 'reference.updated', null, [
                'kind' => $kind, 'entry_id' => $record->id, 'changes' => array_keys($data),
            ]);

            return $record;
        }, 3);

        return (new ReferenceEntryResource($record))->response()->setStatusCode($entry === null ? 201 : 200);
    }
}
