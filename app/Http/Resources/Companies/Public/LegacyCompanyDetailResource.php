<?php

namespace App\Http\Resources\Companies\Public;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class LegacyCompanyDetailResource extends CompanyPublicResource
{
    public static $wrap = null;

    protected function jobs(): AnonymousResourceCollection
    {
        return LegacyCompanyJobResource::collection($this->whenLoaded('jobs'));
    }
}
