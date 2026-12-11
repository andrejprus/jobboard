<?php

namespace App\Http\Resources\Avatars\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class AvatarAuditResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'total' => $this->resource['total'],
            'unassigned' => $this->resource['unassigned'],
            'duplicates' => $this->resource['duplicates'],
            'missing' => $this->resource['missing'],
            'corrupt' => $this->resource['corrupt'],
        ];
    }
}
