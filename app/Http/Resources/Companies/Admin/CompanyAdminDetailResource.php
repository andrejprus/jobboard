<?php

namespace App\Http\Resources\Companies\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CompanyAdminDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...(new CompanyAdminResource($this->resource['company']))->resolve($request),
            'team' => $this->resource['team'],
            'verification_documents' => $this->resource['verification_documents'],
            'history' => $this->resource['history'],
        ];
    }
}
