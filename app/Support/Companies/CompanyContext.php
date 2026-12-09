<?php

namespace App\Support\Companies;

use App\Models\Company;
use Illuminate\Http\Request;

final readonly class CompanyContext
{
    public function __construct(private Request $request) {}

    public function selected(): ?Company
    {
        $parameters = $this->request->validate(['company_id' => ['sometimes', 'required', 'integer', 'min:1']]);
        $companyId = isset($parameters['company_id']) ? (int) $parameters['company_id'] : null;
        $company = CompanyAccess::resolve($this->request->user(), $companyId);
        abort_if($companyId !== null && $company === null, 403, 'You do not have access to this company.');

        return $company;
    }

    public function require(?string $ability = null): Company
    {
        $company = $this->selected();
        abort_if($company === null, 403, 'Select a company to use this workspace.');
        abort_if($ability !== null && ! CompanyAccess::hasAbility($this->request->user(), $company, $ability), 403);

        return $company;
    }
}
