<?php

namespace App\Http\Resources\Users\Admin;

use App\Http\Resources\Users\PrivacyRequestResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class UserAdminDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...(new UserAdminResource($this->resource['user']))->resolve($request),
            'history' => $this->resource['history'],
            'companies' => $this->resource['companies'],
            'active_sessions' => $this->resource['active_sessions'],
            'privacy_requests' => PrivacyRequestResource::collection($this->resource['privacy_requests']),
            'account_deleted_at' => $this->when(
                $this->resource['user']->account_deleted_at !== null,
                fn () => $this->resource['user']->account_deleted_at->toISOString(),
            ),
        ];
    }
}
