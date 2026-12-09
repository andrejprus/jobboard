<?php

namespace App\Queries\Audit;

use App\Models\Audit\AuditLog;
use Illuminate\Database\Eloquent\Model;

final class AdminHistory
{
    /** @param list<string> $prefixes */
    public static function for(Model $record, array $prefixes): array
    {
        return AuditLog::query()
            ->where('subject_type', $record->getMorphClass())
            ->where('subject_id', $record->getKey())
            ->where(fn ($query) => $query->whereNull('meta->sensitive')->orWhere('meta->sensitive', false))
            ->where(function ($query) use ($prefixes) {
                foreach ($prefixes as $prefix) {
                    $query->orWhere('action', 'like', $prefix.'.%');
                }
            })
            ->latest('id')->limit(30)
            ->get(['id', 'actor_id', 'action', 'meta', 'created_at'])->toArray();
    }
}
