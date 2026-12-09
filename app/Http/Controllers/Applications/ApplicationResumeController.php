<?php

namespace App\Http\Controllers\Applications;

use App\Actions\Applications\RecordResumeDownload;
use App\Http\Requests\Administration\SensitiveAccessRequest;
use App\Http\Requests\Applications\ApplicationResumeRequest;
use App\Http\Responses\PrivateFileResponse;
use App\Models\Applications\Application;
use App\Services\Applications\ApplicationDocuments;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ApplicationResumeController
{
    public function candidateDownload(Application $application): StreamedResponse
    {
        Gate::authorize('download', $application);

        return $this->response(ApplicationDocuments::download($application));
    }

    public function employerDownload(ApplicationResumeRequest $request, Application $application, RecordResumeDownload $record): StreamedResponse
    {
        $company = $application->job->company;
        $selected = $request->validated('company_id');
        abort_if($selected !== null && (int) $selected !== (int) $company->id, 403);

        $response = $this->response(ApplicationDocuments::download($application));
        $record->forEmployer($application, $request->user(), $company);

        return $response;
    }

    public function adminDownload(SensitiveAccessRequest $request, Application $application, RecordResumeDownload $record): StreamedResponse
    {
        Gate::authorize('admin.pii');

        $response = $this->response(ApplicationDocuments::download($application));
        $record->forAdmin($application, $request->validated('justification'));

        return $response;
    }

    /** @param array{path: string, filename: string, size: int} $document */
    private function response(array $document): StreamedResponse
    {
        return PrivateFileResponse::download($document['path'], $document['filename'], size: $document['size']);
    }
}
