<?php

namespace App\Queries\Security;

use App\Models\Security\SecurityEvent;
use Illuminate\Pagination\LengthAwarePaginator;

final class SecurityEvents
{
    /** @return LengthAwarePaginator<int, SecurityEvent> */
    public function paginate(?string $type, int $pageSize, int $page): LengthAwarePaginator
    {
        return SecurityEvent::query()->latest('created_at')->latest('id')
            ->when($type, fn ($events) => $events->where('type', $type))
            ->paginate($pageSize, page: $page);
    }
}
