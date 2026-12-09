<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreJobRequest;
use App\Http\Requests\UpdateJobRequest;
use App\Http\Resources\JobEmployerResource;
use App\Http\Resources\JobResource;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\JobFormDetails;
use App\Models\JobListing;
use App\Models\PlatformSetting;
use App\Support\Audit\AuditLogger;
use App\Support\Companies\CompanyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class JobController extends Controller
{
    private const RELATIONS = ['company', 'category', 'jobType', 'skills'];

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => 'nullable|string|max:255', 'category_id' => 'nullable|integer',
            'type' => 'nullable|integer', 'country' => 'nullable|string|max:100',
            'city' => 'nullable|string|max:100', 'company_id' => 'nullable|integer',
        ]);
        $jobs = JobListing::with(self::RELATIONS)->available()->filter($filters)
            ->when(isset($filters['country']), fn ($q) => $q->where('country', $filters['country']))
            ->when(isset($filters['city']), fn ($q) => $q->where('city', $filters['city']))
            ->when(isset($filters['company_id']), fn ($q) => $q->where('company_id', $filters['company_id']))
            ->latest()->orderByDesc('id')->paginate(10)->withQueryString();

        return JobResource::collection($jobs);
    }

    public function store(StoreJobRequest $request, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();
        $companyName = $request->validated('company_name');
        $companyId = $request->validated('company_id');
        $company = CompanyAccess::resolve($user, $companyId);
        abort_if($companyId !== null && $company === null, 403);
        if ($company !== null) {
            Gate::allowIf(CompanyAccess::allows($user, $company, CompanyAccess::JOBS_MANAGE));
        }

        $job = DB::transaction(function () use ($request, $companyName, $user, $company, $audit): JobListing {
            if ($company === null) {
                $company = $user->company()->create([
                    'name' => $companyName, 'slug' => $this->slug($companyName, 5), 'description' => 'Default company profile.',
                ]);
            } elseif ($company->name !== $companyName && CompanyAccess::allows($user, $company, CompanyAccess::COMPANY_MANAGE)) {
                $company->update(['name' => $companyName, 'slug' => $this->slug($companyName, 5)]);
            }

            $settings = $user->settings?->data ?? [];
            $status = ($settings['default_job_visibility'] ?? null) === 'closed' ? 'closed' : 'active';
            if ($status === 'active') {
                $this->assertCanPublish($company);
            }
            $data = $request->safe()->except(['company_name', 'company_id', 'skills']);
            $job = $company->jobs()->create([
                ...$data, 'slug' => $this->slug($data['title'], 6),
                'status' => $status, 'is_draft' => $status === 'closed', 'published_at' => $status === 'active' ? now() : null,
            ]);
            $job->skills()->sync($request->validated('skills') ?? []);
            $audit->record('job.created', $job, ['company_id' => $company->id, 'status' => $status]);

            return $job;
        });

        return (new JobEmployerResource($job->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    public function publicShow(string $slug): JobResource
    {
        $job = JobListing::with([...self::RELATIONS, 'jobFormDetails'])->publiclyVisible()->where('slug', $slug)->firstOrFail();
        $this->recordView($job);

        return new JobResource($job);
    }

    public function show(Request $request, string $slug): JobResource
    {
        $job = JobListing::with([...self::RELATIONS, 'jobFormDetails'])->visibleTo($request->user('sanctum'))->where('slug', $slug)->firstOrFail();
        $this->recordView($job);

        return new JobResource($job);
    }

    public function employerIndex(Request $request): AnonymousResourceCollection
    {
        $params = $request->validate([
            'company_id' => 'nullable|integer|min:1', 'status' => 'nullable|in:active,closed', 'per_page' => 'nullable|integer|min:1|max:50',
        ]);
        $user = $request->user();
        $company = CompanyAccess::resolve($user, $params['company_id'] ?? null);
        abort_unless($company && CompanyAccess::hasAbility($user, $company, CompanyAccess::JOBS_VIEW), 403, 'You do not have access to this company.');

        return JobEmployerResource::collection($company->jobs()->with(self::RELATIONS)->withCount('applications')
            ->when(CompanyAccess::isAssignedOnly($user, $company), fn ($q) => $q->whereIn('id', CompanyAccess::assignedJobIds($user, $company)))
            ->when(isset($params['status']), fn ($q) => $q->where('status', $params['status']))
            ->latest()->orderByDesc('id')->paginate($params['per_page'] ?? 15)->withQueryString());
    }

    public function employerShow(Request $request, int $id): JobEmployerResource
    {
        $job = JobListing::with(self::RELATIONS)->withCount('applications')->findOrFail($id);
        $this->assertCompany($request, $job);
        Gate::authorize('view', $job);
        $job->setRelation('jobHistory', AuditLog::query()
            ->where('subject_type', $job->getMorphClass())->where('subject_id', $job->id)
            ->whereIn('action', ['job.created', 'job.updated', 'job.lifecycle'])
            ->latest()->limit(50)->get(['id', 'actor_id', 'action', 'meta', 'created_at']));

        return new JobEmployerResource($job);
    }

    public function update(UpdateJobRequest $request, string $id, AuditLogger $audit): JsonResponse|JobResource
    {
        $job = JobListing::with('company')->findOrFail($id);
        $this->assertCompany($request, $job);
        if (Gate::denies('update', $job)) {
            return response()->json(['message' => 'You can only edit your own job listings.'], 403);
        }

        DB::transaction(function () use ($request, $job, $audit): void {
            $data = $request->safe()->except(['skills']);
            $changed = $job->fill($data)->getDirty();
            if (isset($changed['status'])) {
                $this->applyLifecycle($job, $data['status'] === 'active' ? 'publish' : 'close');
            }
            $this->auditChanges($job, $audit, 'job.updated');
            $job->save();

            if ($request->has('skills')) {
                $changes = $job->skills()->sync($request->validated('skills') ?? []);
                if ($changes['attached'] !== [] || $changes['detached'] !== []) {
                    $audit->record('job.updated', $job, ['skills' => $changes]);
                }
            }
        });

        return new JobEmployerResource($job->load(self::RELATIONS));
    }

    public function action(Request $request, int $id, AuditLogger $audit): JsonResponse|JobEmployerResource
    {
        $job = JobListing::with(self::RELATIONS)->findOrFail($id);
        $this->assertCompany($request, $job);
        Gate::authorize('update', $job);
        $data = $request->validate(['action' => 'required|in:publish,pause,extend,close,archive,copy', 'expires_at' => 'required_if:action,extend|nullable|date|after:now']);

        if ($data['action'] === 'copy') {
            abort_unless(CompanyAccess::allows($request->user(), $job->company, CompanyAccess::JOBS_MANAGE), 403);
            $copy = DB::transaction(function () use ($job, $audit) {
                $copy = $job->replicate(['published_at', 'closed_at', 'paused_at', 'archived_at', 'expires_at', 'moderated_by', 'moderated_at', 'moderation_note', 'moderation_status', 'views_count']);
                $copy->fill(['status' => 'closed', 'is_draft' => true, 'slug' => $this->slug($job->title, 6)])->save();
                $copy->skills()->sync($job->skills->modelKeys());
                $audit->record('job.created', $copy, ['copied_from' => $job->id]);

                return $copy;
            });

            return (new JobEmployerResource($copy->load(self::RELATIONS)))->response()->setStatusCode(201);
        }

        DB::transaction(function () use ($job, $data, $audit): void {
            $this->applyLifecycle($job, $data['action'], $data['expires_at'] ?? null);
            $this->auditChanges($job, $audit, 'job.lifecycle');
            $job->save();
            if ($data['action'] === 'extend' && ($form = JobFormDetails::forJob($job))) {
                $details = $form->data;
                $details['conditions']['application_deadline'] = $job->expires_at->toDateString();
                $form->update(['data' => $details]);
            }
        });

        return new JobEmployerResource($job);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $job = JobListing::with('company')->findOrFail($id);
        $this->assertCompany($request, $job);
        if (Gate::denies('update', $job)) {
            return response()->json(['message' => 'You can only delete your own job listings.'], 403);
        }
        // Keep submitted applications and recruitment history.
        if ($job->applications()->exists()) {
            return response()->json(['message' => 'Archive this job to keep its application history.'], 409);
        }
        $job->delete();

        return response()->json(['message' => 'Job deleted successfully']);
    }

    private function applyLifecycle(JobListing $job, string $action, ?string $expiresAt = null): void
    {
        if ($action === 'publish') {
            abort_if($job->archived_at !== null, 422, 'Archived jobs must be copied before publication.');
            abort_if($job->expires_at?->isPast() === true, 422, 'Extend this job before publication.');
            $this->assertCanPublish($job->company, $job->id);
        }
        abort_if($job->archived_at !== null && $action === 'extend', 422, 'Archived jobs cannot be extended.');

        $job->fill(match ($action) {
            'publish' => ['status' => 'active', 'is_draft' => false, 'published_at' => $job->published_at ?? now(), 'closed_at' => null, 'paused_at' => null],
            'pause' => ['status' => 'closed', 'paused_at' => $job->paused_at ?? now()],
            'close' => ['status' => 'closed', 'closed_at' => $job->closed_at ?? now(), 'paused_at' => null],
            'archive' => ['status' => 'closed', 'closed_at' => $job->closed_at ?? now(), 'paused_at' => null, 'archived_at' => $job->archived_at ?? now()],
            'extend' => ['expires_at' => $expiresAt],
        });
    }

    private function assertCanPublish(Company $company, ?int $except = null): void
    {
        abort_if(DB::table('company_admin_reviews')->where('company_id', $company->id)->where('publishing_restricted', true)->exists(), 403, 'Job publication is restricted for this company.');
        $limit = (int) PlatformSetting::get('max_active_jobs_per_employer', 0);
        abort_if($limit > 0 && $company->jobs()->available()->when($except, fn ($jobs) => $jobs->whereKeyNot($except))->count() >= $limit, 422, 'This company has reached its active job limit.');
    }

    private function assertCompany(Request $request, JobListing $job): void
    {
        $params = $request->validate(['company_id' => 'nullable|integer|min:1']);
        abort_if(isset($params['company_id']) && (int) $params['company_id'] !== (int) $job->company_id, 403);
    }

    private function auditChanges(JobListing $job, AuditLogger $audit, string $action): void
    {
        $after = $job->getDirty();
        if ($after !== []) {
            $audit->record($action, $job, ['before' => array_intersect_key($job->getRawOriginal(), $after), 'after' => $after]);
        }
    }

    private function recordView(JobListing $job): void
    {
        if ($job->isAvailable()) {
            $job->newQuery()->whereKey($job->id)->increment('views_count');
        }
    }

    private function slug(string $value, int $suffixLength): string
    {
        return Str::slug($value).'-'.Str::lower(Str::random($suffixLength));
    }
}
