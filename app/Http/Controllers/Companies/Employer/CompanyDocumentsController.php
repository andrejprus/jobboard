<?php

namespace App\Http\Controllers\Companies\Employer;

use App\Actions\Companies\ManageCompanyDocument;
use App\Enums\Companies\CompanyDocumentType;
use App\Enums\Companies\CompanyDocumentVisibility;
use App\Http\Requests\Companies\CompanyDocumentsRequest;
use App\Http\Requests\Companies\SaveCompanyDocumentRequest;
use App\Http\Resources\Companies\Employer\CompanyManagedDocumentResource;
use App\Http\Responses\CompanyDocumentFile;
use App\Policies\Companies\CompanyDocumentPolicy;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class CompanyDocumentsController
{
    public function __construct(private CompanyDocumentPolicy $policy, private ManageCompanyDocument $actions) {}

    public function index(CompanyDocumentsRequest $request): AnonymousResourceCollection
    {
        $scope = $request->scope();
        $owner = CompanyAccess::isOwner($scope->actor, $scope->company);
        $visibility = [CompanyDocumentVisibility::Public, CompanyDocumentVisibility::Members];
        if ($request->canManage()) {
            $visibility[] = CompanyDocumentVisibility::Administrators;
        }
        if (CompanyAccess::allows($scope->actor, $scope->company, CompanyAccess::APPLICATIONS_MANAGE)) {
            $visibility[] = CompanyDocumentVisibility::Recruiters;
        }
        $rows = $scope->company->documents()
            ->when(! $request->canManage(), fn ($query) => $query->whereNotIn('type', array_values(array_filter(
                CompanyDocumentType::cases(), static fn (CompanyDocumentType $type): bool => $type->isLegalEvidence(),
            ))))
            ->when(! $owner, fn ($query) => $query->where(
                fn ($entry) => $entry->whereIn('visibility', $visibility)
                    ->orWhere(fn ($private) => $private->where('visibility', CompanyDocumentVisibility::Private)->where('uploaded_by', $scope->actor->id))
            ))->latest('id')->paginate(24, page: $request->safe()->integer('page', 1));

        return CompanyManagedDocumentResource::collection($rows);
    }

    public function store(SaveCompanyDocumentRequest $request): CompanyManagedDocumentResource
    {
        $scope = $request->scope();

        return new CompanyManagedDocumentResource($this->actions->create(
            $scope->company, $scope->actor, $request->validated('file'), $request->safe()->except('file'),
        ));
    }

    public function update(SaveCompanyDocumentRequest $request, int $document): CompanyManagedDocumentResource
    {
        $scope = $request->scope();
        $file = $scope->company->documents()->findOrFail($document);
        abort_unless($this->policy->view($scope->actor, $file, $scope->company), 403);

        return new CompanyManagedDocumentResource($this->actions->update($file, $request->safe()->except('file')));
    }

    public function download(CompanyDocumentsRequest $request, int $document): StreamedResponse
    {
        $scope = $request->scope();
        $file = $scope->company->documents()->findOrFail($document);
        abort_unless($this->policy->view($scope->actor, $file, $scope->company), 403);

        return CompanyDocumentFile::download($file);
    }

    public function destroy(CompanyDocumentsRequest $request, int $document): Response
    {
        $scope = $request->scope();
        abort_unless($request->canManage(), 403);
        $file = $scope->company->documents()->findOrFail($document);
        abort_unless($this->policy->view($scope->actor, $file, $scope->company), 403);
        $this->actions->delete($file);

        return response()->noContent();
    }
}
