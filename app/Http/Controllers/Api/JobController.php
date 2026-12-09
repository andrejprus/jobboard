<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreJobRequest;
use App\Http\Requests\UpdateJobRequest;
use App\Http\Resources\JobResource;
use App\Models\JobListing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class JobController extends Controller
{
    /**
     * Relations every single-job response carries.
     */
    private const RELATIONS = ['company', 'category', 'jobType', 'skills'];

    /**
     * Active jobs, filtered by search / category_id / type and paginated.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $jobs = JobListing::with(self::RELATIONS)
            ->active()
            ->filter($request->only(['search', 'category_id', 'type']))
            ->latest()
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return JobResource::collection($jobs);
    }

    /**
     * Post a job for the employer's company (created, or renamed, from `company_name`).
     */
    public function store(StoreJobRequest $request): JsonResponse
    {
        $user = $request->user();
        $companyName = $request->validated('company_name');
        $company = $user->company;

        if (! $company) {
            $company = $user->company()->create([
                'name' => $companyName,
                'slug' => $this->slug($companyName, 5),
                'description' => 'Default company profile.',
            ]);
        } elseif ($company->name !== $companyName) {
            $company->update([
                'name' => $companyName,
                'slug' => $this->slug($companyName, 5),
            ]);
        }

        $data = $request->safe()->except(['company_name', 'skills']);
        $job = $company->jobs()->create([
            ...$data,
            'slug' => $this->slug($data['title'], 6),
            'status' => 'active',
        ]);
        $job->skills()->sync($request->validated('skills') ?? []);

        return (new JobResource($job->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $slug): JobResource
    {
        $job = JobListing::with(self::RELATIONS)
            ->where('slug', $slug)
            ->firstOrFail();

        return new JobResource($job);
    }

    /**
     * Update a job of the employer's own company. The slug never changes, so links keep working.
     */
    public function update(UpdateJobRequest $request, string $id): JsonResponse|JobResource
    {
        $job = JobListing::findOrFail($id);

        if (! $job->isOwnedBy($request->user())) {
            return response()->json(['message' => 'You can only edit your own job listings.'], 403);
        }

        $job->update($request->safe()->except(['skills']));

        if ($request->has('skills')) {
            $job->skills()->sync($request->validated('skills') ?? []);
        }

        return new JobResource($job->load(self::RELATIONS));
    }

    /**
     * Delete a job of the employer's own company.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $job = JobListing::findOrFail($id);

        if (! $job->isOwnedBy($request->user())) {
            return response()->json(['message' => 'You can only delete your own job listings.'], 403);
        }

        $job->delete();

        return response()->json(['message' => 'Job deleted successfully']);
    }

    private function slug(string $value, int $suffixLength): string
    {
        return Str::slug($value).'-'.Str::lower(Str::random($suffixLength));
    }
}
