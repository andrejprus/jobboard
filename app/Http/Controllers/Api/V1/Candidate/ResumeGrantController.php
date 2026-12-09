<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use App\Models\Candidate\Resume;
use App\Models\Candidate\ResumeGrant;
use App\Models\Company;
use App\Support\Cabinets\ApplicationDocuments;
use App\Support\Candidates\CandidateActivity;
use App\Support\Candidates\CandidatePrivacy;
use App\Support\Companies\CompanyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResumeGrantController
{
    public function store(Request $request, int $id): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'version_id' => 'required|integer|min:1',
            'company_id' => 'required|integer|exists:companies,id',
        ]);

        if (in_array((int) $data['company_id'], CandidatePrivacy::read($user)['hidden_company_ids'], true)) {
            throw ValidationException::withMessages(['company_id' => 'Remove this company from your hidden companies before sharing a resume.']);
        }

        $grant = DB::transaction(function () use ($user, $data, $id) {
            $resume = Resume::query()->where('user_id', $user->id)->findOrFail($id);
            abort_unless($resume->visibility === 'shared', 409, 'Set this resume to company sharing first.');
            $version = $resume->versions()->findOrFail($data['version_id']);

            return ResumeGrant::query()->firstOrCreate([
                'resume_version_id' => $version->id, 'company_id' => $data['company_id'],
            ]);
        }, attempts: 3);

        return response()->json(['data' => ['id' => $grant->id]], $grant->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(Request $request, int $id, int $grant): Response
    {
        $resume = Resume::query()->where('user_id', $request->user()->id)->findOrFail($id);
        $resume->grants()->findOrFail($grant)->delete();

        return response()->noContent();
    }

    public function employerIndex(Request $request, int $candidate): JsonResponse
    {
        $company = $this->authorizedCompany($request);
        $grants = ResumeGrant::query()->availableTo($company)
            ->whereHas('version.resume', fn (Builder $resume) => $resume->where('user_id', $candidate))
            ->with('version.resume')->latest('id')->get()->map(fn (ResumeGrant $grant) => [
                'id' => $grant->id,
                'title' => $grant->version->resume->title,
                'language' => $grant->version->resume->language,
                'version' => $grant->version->version,
                'format' => $grant->version->format,
                'created_at' => $grant->version->created_at?->toIso8601String(),
                'download_url' => route('audience.employer.resume-grants.download', [
                    'grant' => $grant->id, 'company_id' => $company->id,
                ], false),
            ]);

        return response()->json(['data' => $grants]);
    }

    public function employerDownload(Request $request, int $grant): StreamedResponse
    {
        $company = $this->authorizedCompany($request);
        $record = ResumeGrant::query()->availableTo($company)->with('version.resume.owner')->findOrFail($grant);
        $version = $record->version;
        $disk = Storage::disk('local');
        abort_unless(ApplicationDocuments::isResumePath($version->path) && $disk->exists($version->path), 404);

        $response = $disk->download($version->path, $version->safeFilename(), [
            'Cache-Control' => 'private, no-store', 'Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff',
        ]);
        CandidateActivity::record($version->resume->owner, 'resume_download', $request->user(), $company, $version->id);

        return $response;
    }

    private function authorizedCompany(Request $request): Company
    {
        $params = $request->validate(['company_id' => 'sometimes|integer|min:1']);
        $user = $request->user();
        $company = CompanyAccess::resolve($user, $params['company_id'] ?? null);
        abort_unless($company && CompanyAccess::allows($user, $company, CompanyAccess::CANDIDATES_SEARCH), 403);

        return $company;
    }
}
