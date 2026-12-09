<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CompanyController extends Controller
{
    public function index(): JsonResponse
    {
        $companies = Company::query()
            ->withCount(['jobs' => fn (Builder $q) => $q->active()])
            ->orderBy('name')
            ->paginate(15);

        return response()->json($companies);
    }

    public function show(string $slug): JsonResponse
    {
        $company = Company::where('slug', $slug)
            ->with(['jobs' => fn ($q) => $q->active()->with(['category', 'jobType'])->latest()])
            ->firstOrFail();

        return response()->json($company);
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

        if ((int) $company->user_id !== (int) $request->user()->id) {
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
