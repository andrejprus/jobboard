<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Public\CompanyPublicResource;
use App\Support\Companies\CompanyAccess;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CompanyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $companies = $this->visibleCompanies()->paginate(15)
            ->through(fn (Company $company) => (new CompanyPublicResource($company))->resolve($request));

        return response()->json($companies);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $company = $this->companyWithJobs($slug);
        $data = (new CompanyPublicResource($company))->resolve($request);
        $data['jobs'] = $company->jobs->map(fn ($job) => [
            ...$job->only(['id', 'title', 'slug', 'location', 'salary_range', 'status', 'created_at']),
            'category' => $job->category?->only(['id', 'name', 'slug']),
            'job_type' => $job->jobType?->only(['id', 'name', 'slug']),
        ]);

        return response()->json($data);
    }

    public function publicIndex(): AnonymousResourceCollection
    {
        return CompanyPublicResource::collection($this->visibleCompanies()->paginate(15));
    }

    public function publicShow(string $slug): CompanyPublicResource
    {
        return new CompanyPublicResource($this->companyWithJobs($slug));
    }

    private function visibleCompanies(): Builder
    {
        return Company::query()->withCount(['jobs' => fn (Builder $q) => $q->available()])->orderBy('name')->orderBy('id');
    }

    private function companyWithJobs(string $slug): Company
    {
        return Company::with('publicProfile')->where('slug', $slug)
            ->with(['jobs' => fn ($q) => $q->available()->with(['company', 'category', 'jobType'])->latest()])
            ->firstOrFail();
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->company) {
            return response()->json(['message' => 'You already have a company profile.'], 409);
        }

        $data = $request->validate($this->rules(required: true));
        $company = $user->company()->create([
            ...$data,
            'slug' => $this->slug($data['name']),
        ]);

        return response()->json($company, 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $company = Company::findOrFail($id);

        if (! CompanyAccess::allows($request->user(), $company, CompanyAccess::COMPANY_MANAGE)) {
            return response()->json(['message' => 'You can only edit your own company.'], 403);
        }

        $data = $request->validate($this->rules(required: false));
        if (isset($data['name']) && $data['name'] !== $company->name) {
            $data['slug'] = $this->slug($data['name']);
        }
        $company->update($data);

        return response()->json($company);
    }

    /**
     * @return array<string, string>
     */
    private function rules(bool $required): array
    {
        return [
            'name' => ($required ? 'required' : 'sometimes|required').'|string|max:255',
            'description' => 'nullable|string',
            'website' => 'nullable|url|max:255',
            'logo' => 'nullable|url|max:255',
        ];
    }

    private function slug(string $name): string
    {
        return Str::slug($name).'-'.Str::lower(Str::random(5));
    }
}
