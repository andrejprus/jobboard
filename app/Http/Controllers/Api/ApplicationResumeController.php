<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\Admin\SensitiveAccessRequest;
use App\Http\Requests\Applications\ApplicationResumeRequest;
use App\Models\Application;
use App\Support\Audit\AuditLogger;
use App\Support\Cabinets\ApplicationDocuments;
use App\Support\Candidates\CandidateActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ApplicationResumeController
{
    public function candidateDownload(Request $request, Application $application): StreamedResponse
    {
        Gate::authorize('download', $application);

        return $this->response($application);
    }

    public function employerDownload(ApplicationResumeRequest $request, Application $application): StreamedResponse
    {
        $data = $request->validated();
        $company = $application->job->company;
        abort_if(isset($data['company_id']) && (int) $data['company_id'] !== (int) $company->id, 403);

        $response = $this->response($application);
        CandidateActivity::record($application->user, 'resume_download', $request->user(), $company, $application->resume_version_id);

        return $response;
    }

    public function adminDownload(SensitiveAccessRequest $request, Application $application, AuditLogger $audit): StreamedResponse
    {
        Gate::authorize('admin.pii');
        $data = $request->validated();
        $response = $this->response($application);
        $audit->recordSensitive('applications.resume.downloaded', $application, $data['justification']);

        return $response;
    }

    private function response(Application $application): StreamedResponse
    {
        $path = $application->resume_path;
        $disk = Storage::disk('local');
        abort_unless(ApplicationDocuments::isResumePath($path) && $disk->exists($path), 404);

        return $disk->download($path, ApplicationDocuments::filename($application), [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
