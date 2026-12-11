<?php

namespace App\Queries\Users;

use App\Enums\Users\PrivacyRequestKind;
use App\Enums\Users\PrivacyRequestStatus;
use App\Models\Users\CandidatePrivacyRequest;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use stdClass;

final class PrivacyRequests
{
    public const FIELDS = ['id', 'kind', 'status', 'resolution_note', 'created_at', 'updated_at'];

    public function approvedExport(int $userId, int $requestId): bool
    {
        return CandidatePrivacyRequest::query()->where([
            'id' => $requestId, 'user_id' => $userId,
            'kind' => PrivacyRequestKind::Export->value, 'status' => PrivacyRequestStatus::Approved->value,
        ])->exists();
    }

    /** @return LengthAwarePaginator<int, stdClass> */
    public function paginate(int $userId, int $page): LengthAwarePaginator
    {
        return CandidatePrivacyRequest::query()->where('user_id', $userId)
            ->orderByDesc('id')->paginate(15, self::FIELDS, page: $page)->through(self::row(...));
    }

    /** @return Collection<int, stdClass> */
    public function recent(int $userId): Collection
    {
        return CandidatePrivacyRequest::query()->where('user_id', $userId)
            ->latest('id')->limit(30)->get(self::FIELDS)->map(self::row(...));
    }

    private static function row(CandidatePrivacyRequest $request): stdClass
    {
        return (object) $request->getRawOriginal();
    }
}
