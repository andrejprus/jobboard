<?php

namespace App\Actions\Companies;

use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Services\Companies\CompanySlug;
use Illuminate\Support\Facades\DB;

final class UpdateCompany
{
    public function __construct(private readonly RetargetPublicSlug $redirects) {}

    public function __invoke(Company $company, array $data): Company
    {
        return DB::transaction(function () use ($company, $data) {
            $current = Company::query()->lockForUpdate()->findOrFail($company->id);
            $previousSlug = $current->slug;
            if (isset($data['name']) && $data['name'] !== $current->name) {
                $data['slug'] = CompanySlug::forName($data['name']);
            }

            $current->update($data);
            if ($current->wasChanged('slug') && filled($previousSlug)) {
                $this->redirects->handle(route('web.public.company', ['slug' => $previousSlug], absolute: false), route('web.public.company', ['slug' => $current->slug], absolute: false));
            }
            if ($current->wasChanged('description')) {
                CompanyProfile::query()->whereKey($current->id)->update(['description_document' => null]);
            }

            return $current;
        }, attempts: 3);
    }
}
