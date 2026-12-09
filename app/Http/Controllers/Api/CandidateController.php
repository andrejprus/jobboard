<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CandidateDirectoryResource;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\User;
use App\Support\BooleanSearch;
use App\Support\Cabinets\CandidateMatchEvidence;
use App\Support\Cabinets\CandidateVisibility;
use App\Support\Candidates\CandidateActivity;
use App\Support\Companies\CompanyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CandidateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'search' => 'nullable|string|max:255',
            'profession' => 'nullable|string|max:100',
            'country' => 'nullable|string|max:100',
            'city' => 'nullable|string|max:100',
            'qualification' => 'nullable|string|max:100',
            'experience' => 'nullable|numeric|min:0|max:100',
            'relocate' => 'nullable|boolean',
            'language' => 'nullable|string|max:100',
            'education' => 'nullable|string|max:150',
            'certificate' => 'nullable|string|max:150',
            'work_format' => 'nullable|string|max:150',
            'available_by' => 'nullable|date_format:Y-m-d',
            'salary_max' => 'nullable|numeric|min:0|max:1000000000',
            'currency' => 'required_with:salary_max|nullable|alpha:ascii|size:3',
        ]);
        $company = $this->company($request);
        $query = CandidateVisibility::query($company)->with(['skills', 'settings', 'careerProfile']);

        $search = trim($data['search'] ?? '');
        if ($search !== '') {
            BooleanSearch::apply($query, $search, function (Builder $q, string $term) {
                BooleanSearch::whereContains($q, 'users.name', $term);
                $q->orWhere(fn (Builder $contact) => BooleanSearch::whereContains($contact, 'users.email', $term)
                    ->whereHas('settings', fn (Builder $settings) => $settings->where('data->show_contact_to_employers', true)));
                $q->orWhereHas('skills', fn (Builder $s) => BooleanSearch::whereContains($s, 'skills.name', $term));
                $q->orWhereHas('careerProfile', function (Builder $profile) use ($term): void {
                    BooleanSearch::whereContains($profile, 'data->headline', $term);
                    BooleanSearch::whereContains($profile, 'data->profession', $term, 'or');
                    BooleanSearch::whereContains($profile, 'data->specialization', $term, 'or');
                });
            });
        }

        foreach (['profession', 'country', 'city', 'qualification'] as $field) {
            if (isset($data[$field])) {
                $query->whereHas('careerProfile', fn (Builder $profile) => BooleanSearch::whereContains($profile, 'data->'.$field, $data[$field]));
            }
        }
        if (isset($data['experience'])) {
            $query->whereHas('careerProfile', fn (Builder $profile) => $profile->where('data->experience_years', '>=', (float) $data['experience']));
        }
        if (isset($data['relocate'])) {
            $query->whereHas('careerProfile', fn (Builder $profile) => $profile->where('data->preferences->relocate', (bool) $data['relocate']));
        }

        foreach (['language' => ['language', 'language'], 'education' => ['education', 'education_level'], 'certificate' => ['certificate', 'name']] as $filter => [$type, $field]) {
            if (isset($data[$filter])) {
                $query->whereHas('careerEntries', fn (Builder $entry) => BooleanSearch::whereContains(
                    $entry->where('type', $type), 'data->'.$field, $data[$filter],
                ));
            }
        }
        if (isset($data['work_format'])) {
            $query->whereHas('careerProfile', fn (Builder $profile) => $profile->whereJsonContains('data->preferences->work_formats', $data['work_format']));
        }
        if (isset($data['available_by'])) {
            $query->whereHas('careerProfile', fn (Builder $profile) => $profile
                ->where('data->preferences->available_from', '<=', $data['available_by']));
        }
        if (isset($data['salary_max'])) {
            $query->whereHas('careerProfile', fn (Builder $profile) => $profile
                ->where('data->preferences->currency', strtoupper($data['currency']))
                ->where('data->preferences->salary_period', 'month')
                ->where('data->preferences->minimum_salary', '<=', (float) $data['salary_max']));
        }

        $skillIds = $this->skillIds($request->input('skills'));
        if ($skillIds !== []) {
            $query->whereHas('skills', fn (Builder $q) => $q->whereIn('skills.id', $skillIds))
                ->withCount(['skills' => fn (Builder $q) => $q->whereIn('skills.id', $skillIds)])
                ->orderByDesc('skills_count');
        }

        return response()->json($query->orderBy('users.name')->orderBy('users.id')->paginate(15)->withQueryString()
            ->through(fn (User $candidate) => new CandidateDirectoryResource($candidate, companyId: $company->id)));
    }

    public function match(Request $request, string $id): JsonResponse
    {
        $job = JobListing::with(['skills', 'company'])->findOrFail($id);
        $company = $this->company($request, $job);
        if (! $company || ! CompanyAccess::allows($request->user(), $company, CompanyAccess::JOBS_VIEW, $job->id)) {
            return response()->json(['message' => 'You can only match candidates for your own jobs.'], 403);
        }

        $skillIds = $job->skills->modelKeys();
        $hasStructuredRequirements = array_filter($job->matching_requirements ?? [], fn ($value) => $value !== null && $value !== []) !== [];
        $candidates = CandidateVisibility::query($company)
            ->when(! $hasStructuredRequirements, fn (Builder $query) => $query->whereHas('skills', fn (Builder $q) => $q->whereIn('skills.id', $skillIds)))
            ->with(['skills', 'settings', 'careerProfile', 'careerEntries'])
            ->withCount(['skills' => fn (Builder $q) => $q->whereIn('skills.id', $skillIds)])
            ->orderByDesc('skills_count')
            ->orderBy('users.name')
            ->orderBy('users.id')
            ->paginate(15)
            ->through(fn (User $candidate) => new CandidateDirectoryResource($candidate
                ->setRelation('matchEvidence', CandidateMatchEvidence::calculate($job, $candidate)), companyId: $company->id));

        return response()->json([
            'job' => $job->only(['id', 'title', 'slug']),
            'criteria' => ['listed_skills' => $job->skills->map->only(['id', 'name'])->values(), 'basis' => 'documented_skills_overlap'],
            'candidates' => $candidates,
        ]);
    }

    public function show(Request $request, int $candidate): CandidateDirectoryResource
    {
        $company = $this->company($request);
        $profile = CandidateVisibility::query($company)->with(['settings', 'skills', 'careerProfile', 'careerEntries'])->findOrFail($candidate);
        if (CompanyAccess::hasAbility($request->user(), $company, CompanyAccess::APPLICATIONS_VIEW)) {
            $applications = $profile->applications()->whereHas('job', fn (Builder $job) => $job
                ->where('company_id', $company->id)->when(CompanyAccess::isAssignedOnly($request->user(), $company),
                    fn (Builder $work) => $work->whereIn('id', CompanyAccess::assignedJobIds($request->user(), $company))))
                ->with('job:id,title')->latest()->limit(30)->get(['id', 'job_id', 'status', 'withdrawn_at', 'created_at']);
            $profile->setRelation('companyApplications', $applications->map(fn ($application) => [
                'id' => $application->id, 'job_id' => $application->job_id, 'job_title' => $application->job->title,
                'status' => $application->withdrawn_at ? 'withdrawn' : $application->status,
                'created_at' => $application->created_at?->toIso8601String(),
            ]));
        }
        CandidateActivity::record($profile, 'profile_view', $request->user(), $company, $profile->id);

        return new CandidateDirectoryResource($profile, detailed: true, companyId: $company->id);
    }

    public function publicShow(int $candidate): CandidateDirectoryResource
    {
        $profile = CandidateVisibility::query(null)->with(['skills', 'settings', 'careerProfile', 'careerEntries'])->findOrFail($candidate);

        return new CandidateDirectoryResource($profile, employer: false, detailed: true);
    }

    public function invite(Request $request, int $candidate): JsonResponse
    {
        $data = $request->validate(['job_id' => 'required|integer']);
        $job = JobListing::available()->with('company')->findOrFail($data['job_id']);
        $company = $this->company($request, $job);
        abort_unless($company && CompanyAccess::allows($request->user(), $company, CompanyAccess::JOBS_VIEW, $job->id), 403);
        $profile = CandidateVisibility::query($company)->findOrFail($candidate);
        $created = DB::transaction(function () use ($profile, $request, $company, $job): bool {
            $key = ['user_id' => $profile->id, 'company_id' => $company->id, 'kind' => 'application_invite', 'subject_id' => $job->id];
            if (DB::table('candidate_activity_events')->where($key)->exists()) {
                return false;
            }
            CandidateActivity::record($profile, 'application_invite', $request->user(), $company, $job->id);
            DB::table('cabinet_notifications')->insert([
                'user_id' => $profile->id,
                'title' => 'Invitation to apply',
                'message' => $company->name.' invited you to apply for '.$job->title.'.',
                'created_at' => now(), 'updated_at' => now(),
            ]);

            return true;
        });

        return response()->json(['data' => ['candidate_id' => $profile->id, 'job_id' => $job->id]], $created ? 201 : 200);
    }

    private function company(Request $request, ?JobListing $job = null): ?Company
    {
        $params = $request->validate(['company_id' => 'sometimes|integer|min:1']);
        if ($job && isset($params['company_id']) && (int) $params['company_id'] !== (int) $job->company_id) {
            abort(403);
        }

        $company = $job?->company ?? CompanyAccess::resolve($request->user(), $params['company_id'] ?? null);
        $allowed = $company && CompanyAccess::allows($request->user(), $company, CompanyAccess::CANDIDATES_SEARCH, $job?->id);
        abort_unless($allowed || $job !== null, 403, 'A company with candidate search access is required.');

        return $allowed ? $company : null;
    }

    /** @return list<int> */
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
