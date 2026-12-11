<?php

namespace App\Http\Resources\Avatars\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class AvatarSyncResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'dry_run' => $this->resource['dry_run'],
            'total' => $this->resource['total'],
            'created' => $this->resource['created'],
            'unchanged' => $this->resource['unchanged'],
            'repaired' => $this->resource['repaired'],
        ];
    }
}
