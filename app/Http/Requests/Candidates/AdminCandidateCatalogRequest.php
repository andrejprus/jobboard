<?php

namespace App\Http\Requests\Candidates;

use App\Http\Requests\Users\AdminUserCatalogRequest;

final class AdminCandidateCatalogRequest extends AdminUserCatalogRequest
{
    protected function statuses(): array
    {
        return [...parent::statuses(), 'hidden'];
    }
}
