<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\JobListing;
use App\Models\User;
use App\Support\BooleanSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CandidateController extends Controller
{
    /**
     * Search seekers. `search` is a Boolean query (`PHP AND Laravel`, `Vue OR React`,
     * `PHP NOT WordPress`, `"Tailwind CSS"`, `-jQuery`) where a term matches the seeker's
     * name, email or any of their skill names. `skills` (array or comma-separated ids)
     * keeps seekers with at least one of those skills, best match first.
     */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['search' => 'nullable|string|max:255']);

        $query = User::query()->where('role', 'seeker')->with('skills');

        $search = trim((string) $request->input('search'));
        if ($search !== '') {
            BooleanSearch::apply($query, $search, function (Builder $q, string $term) {
                BooleanSearch::whereContains($q, 'users.name', $term);
                BooleanSearch::whereContains($q, 'users.email', $term, 'or');
                $q->orWhereHas('skills', fn (Builder $s) => BooleanSearch::whereContains($s, 'skills.name', $term));
            });
        }

        $skillIds = $this->skillIds($request->input('skills'));
        if ($skillIds !== []) {
            $query->whereHas('skills', fn (Builder $q) => $q->whereIn('skills.id', $skillIds))
                ->withCount(['skills' => fn (Builder $q) => $q->whereIn('skills.id', $skillIds)])
                ->orderByDesc('skills_count');
        }

        return response()->json($query->orderBy('users.name')->orderBy('users.id')->paginate(15)->withQueryString());
    }

    /**
     * Seekers who have any of the job's skills, ordered by how many they have. Only the
     * employer who posted the job may see its matches.
     */
    public function match(Request $request, string $id): JsonResponse
    {
        $job = JobListing::with('skills')->findOrFail($id);

        if (! $job->isOwnedBy($request->user())) {
            return response()->json(['message' => 'You can only match candidates for your own jobs.'], 403);
        }

        // A job without skills matches nobody: whereIn([]) yields an empty paginator.
        $skillIds = $job->skills->modelKeys();
        $candidates = User::query()
            ->where('role', 'seeker')
            ->whereHas('skills', fn (Builder $q) => $q->whereIn('skills.id', $skillIds))
            ->with('skills')
            ->withCount(['skills' => fn (Builder $q) => $q->whereIn('skills.id', $skillIds)])
            ->orderByDesc('skills_count')
            ->orderBy('users.name')
            ->orderBy('users.id')
            ->paginate(15);

        return response()->json([
            'job' => $job->only(['id', 'title', 'slug']),
            'candidates' => $candidates,
        ]);
    }

    /**
     * Accepts `[1, 2]`, `["1", "2"]` or `"1,2"`; anything that is not a positive integer id is ignored.
     *
     * @return list<int>
     */
    private function skillIds(mixed $input): array
    {
        if (is_string($input)) {
            $input = explode(',', $input);
        }
        if (! is_array($input)) {
            return [];
        }

        return collect($input)
            ->filter(fn ($id) => is_int($id) || (is_string($id) && preg_match('/^\s*\d+\s*$/', $id) === 1))
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();
    }
}
