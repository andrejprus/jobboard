<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Requests\Admin\AdminFilters;
use App\Http\Resources\Admin\ApplicationAdminResource;
use App\Models\Application;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Schema;

final class ApplicationController
{
    public function index(AdminFilters $request): AnonymousResourceCollection
    {
        $query = Application::query()->select('applications.*')->with(['job:id,title,company_id', 'job.company:id,name']);

        if (Schema::hasTable('recruitment_cases')) {
            $query->leftJoin('recruitment_cases', 'recruitment_cases.application_id', '=', 'applications.id')
                ->addSelect('recruitment_cases.public_status');
        }

        if ($company = $request->validated('company')) {
            $query->whereHas('job', fn (Builder $q) => $q->where('company_id', $company));
        }

        if ($status = $request->validated('status')) {
            $query->whereRaw(Schema::hasTable('recruitment_cases')
                ? 'COALESCE(recruitment_cases.public_status, applications.status) = ?'
                : 'applications.status = ?', [$status]);
        }

        return ApplicationAdminResource::collection($query->latest('applications.created_at')->latest('applications.id')
            ->paginate($request->pageSize())->withQueryString());
    }
}
