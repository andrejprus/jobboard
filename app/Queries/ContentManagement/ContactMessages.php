<?php

namespace App\Queries\ContentManagement;

use App\Models\ContentManagement\ContactMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

final class ContactMessages
{
    /** @return LengthAwarePaginator<int, ContactMessage> */
    public function paginate(bool $resolved, int $page): LengthAwarePaginator
    {
        return ContactMessage::query()
            ->when($resolved, fn (Builder $query) => $query->whereNotNull('resolved_at'),
                fn (Builder $query) => $query->whereNull('resolved_at'))
            ->latest('id')->paginate(20, page: $page);
    }
}
