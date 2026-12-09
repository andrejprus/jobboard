<?php

namespace App\Queries\Users;

use App\Enums\Users\PrivacyRequestKind;
use App\Enums\Users\PrivacyRequestStatus;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class PrivacyRequests
{
    public const FIELDS = ['id', 'kind', 'status', 'resolution_note', 'created_at', 'updated_at'];

    public function approvedExport(int $userId, int $requestId): bool
    {
        return DB::table('candidate_privacy_requests')->where([
            'id' => $requestId, 'user_id' => $userId,
            'kind' => PrivacyRequestKind::Export->value, 'status' => PrivacyRequestStatus::Approved->value,
        ])->exists();
    }

    public function paginate(int $userId, int $page): LengthAwarePaginator
    {
        return DB::table('candidate_privacy_requests')->where('user_id', $userId)
            ->orderByDesc('id')->paginate(15, self::FIELDS, page: $page);
    }

    public function recent(int $userId): Collection
    {
        return DB::table('candidate_privacy_requests')->where('user_id', $userId)
            ->latest('id')->limit(30)->get(self::FIELDS);
    }
}
