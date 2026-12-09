<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use App\Http\Requests\Candidate\CandidateCompanyContextRequest;
use App\Http\Requests\Candidate\StoreResumeGrantRequest;
use App\Models\Candidate\Resume;
use App\Models\Candidate\ResumeGrant;
use App\Models\Company;
use App\Support\Candidates\CandidateActivity;
use App\Support\Candidates\CandidatePrivacy;
use App\Support\Companies\CompanyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResumeGrantController
{
    public function store(StoreResumeGrantRequest $request, int $id): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        if (in_array((int) $data['company_id'], CandidatePrivacy::read($user)['hidden_company_ids'], true)) {
            throw ValidationException::withMessages(['company_id' => __('career_validation.resume_hidden_company')]);
        }

        $grant = DB::transaction(function () use ($user, $data, $id) {
            $resume = Resume::query()->where('user_id', $user->id)->findOrFail($id);
            abort_unless(in_array($resume->visibility, Resume::DISCOVERABLE, true), 409, __('career_validation.resume_not_shareable'));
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

    public function employerIndex(CandidateCompanyContextRequest $request, int $candidate): JsonResponse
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
                'preview_url' => in_array($grant->version->format, ['html', 'pdf', 'docx'], true)
                    ? route('audience.employer.resume-grants.download', [
                        'grant' => $grant->id, 'company_id' => $company->id, 'preview' => 1,
                    ], false) : null,
            ]);

        return response()->json(['data' => $grants]);
    }

    public function employerDownload(CandidateCompanyContextRequest $request, int $grant): Response|StreamedResponse
    {
        $company = $this->authorizedCompany($request);
        $record = ResumeGrant::query()->availableTo($company)->with('version.resume.owner')->findOrFail($grant);
        $version = $record->version;
        $preview = $request->boolean('preview') && in_array($version->format, ['html', 'pdf', 'docx'], true);
        $response = ResumeController::documentResponse($version, $preview);
        CandidateActivity::record($version->resume->owner, $preview ? 'resume_view' : 'resume_download', $request->user(), $company, $version->id);

        return $response;
    }

    private function authorizedCompany(CandidateCompanyContextRequest $request): Company
    {
        $params = $request->validated();
        $user = $request->user();
        $company = CompanyAccess::resolve($user, $params['company_id'] ?? null);
        abort_unless($company && CompanyAccess::allows($user, $company, CompanyAccess::CANDIDATES_SEARCH), 403);

        return $company;
    }
}
