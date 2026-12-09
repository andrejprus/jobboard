<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Requests\Admin\AdminFilters;
use App\Http\Resources\Admin\CandidateAdminResource;
use App\Models\User;
use App\Support\Admin\AdminHistory;
use App\Support\Admin\AdminUsers;
use App\Support\Audit\AuditLogger;
use App\Support\BooleanSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class CandidateController
{
    private function query(AdminUsers $users, array $filters): Builder
    {
        $search = $filters['search'] ?? null;
        unset($filters['search']);
        $candidates = $users->catalog([...$filters, 'role' => 'candidate'])
            ->with('settings:user_id,data')->withExists('skills')->leftJoin('candidate_profile_reviews', 'candidate_profile_reviews.user_id', '=', 'users.id')
            ->addSelect('candidate_profile_reviews.hidden as profile_hidden');

        if ($search) {
            BooleanSearch::whereContains($candidates, 'users.name', $search);
        }

        if (Schema::hasTable('candidate_profiles')) {
            $candidates->addSelect('candidate_profiles.updated_at as profile_updated_at');
        }

        if (Schema::hasTable('candidate_profile_entries')) {
            $candidates->addSelect([
                'entry_types' => DB::table('candidate_profile_entries')->selectRaw('group_concat(DISTINCT type)')->whereColumn('user_id', 'users.id'),
            ]);
        }

        if (Schema::hasTable('candidate_resumes')) {
            $candidates->addSelect([
                'resume_count' => DB::table('candidate_resumes')->selectRaw('count(*)')->whereNull('deleted_at')->whereColumn('user_id', 'users.id'),
            ]);
        }

        if (($filters['status'] ?? null) === 'hidden') {
            $candidates->where('candidate_profile_reviews.hidden', true);
        }
        if (($filters['status'] ?? null) === 'active') {
            $candidates->where(fn (Builder $q) => $q
                ->whereNull('candidate_profile_reviews.hidden')->orWhere('candidate_profile_reviews.hidden', false));
        }

        return $candidates;
    }

    public function index(AdminFilters $request, AdminUsers $users): AnonymousResourceCollection
    {
        return CandidateAdminResource::collection($this->query($users, $request->validated())
            ->paginate($request->pageSize())->withQueryString());
    }

    public function show(Request $request, int $candidate, AdminUsers $users): JsonResponse
    {
        $user = $this->query($users, [])->whereKey($candidate)->firstOrFail();

        return response()->json(['data' => [
            ...(new CandidateAdminResource($user))->resolve($request),
            'history' => AdminHistory::for($user, ['candidate']),
        ]]);
    }

    public function update(Request $request, int $candidate, AdminUsers $users, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'hidden' => 'required|boolean',
            'note' => 'required|string|max:1000',
        ]);

        $user = User::query()->candidates()->findOrFail($candidate);
        DB::transaction(function () use ($request, $data, $user, $audit) {
            DB::table('candidate_profile_reviews')->upsert([[
                'user_id' => $user->id, 'hidden' => (bool) $data['hidden'], 'note' => $data['note'],
                'updated_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]], ['user_id'], ['hidden', 'note', 'updated_by', 'updated_at']);

            $audit->record($data['hidden'] ? 'candidate.hidden' : 'candidate.restored', $user, ['reason' => $data['note']]);
        }, 3);

        return $this->show($request, $candidate, $users);
    }

    public function contacts(Request $request, int $candidate, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate(['justification' => AuditLogger::JUSTIFICATION_RULE]);
        $user = User::query()->candidates()->findOrFail($candidate);

        $profile = Schema::hasTable('candidate_profiles')
            ? json_decode(DB::table('candidate_profiles')->where('user_id', $user->id)->value('data') ?? '{}', true, flags: JSON_THROW_ON_ERROR)
            : [];

        $audit->recordSensitive('candidate.contacts_accessed', $user, $data['justification']);

        return response()->json(['data' => ['email' => $user->email, 'phone' => $profile['phone'] ?? null]])
            ->header('Cache-Control', 'no-store');
    }
}
