<?php

namespace App\Actions\Users;

use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\LazyCollection;

final readonly class ExportUserCatalog
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  list<int|string>|null  $ids
     * @return LazyCollection<int, User>
     */
    public function handle(User $actor, string $justification, ?array $ids = null): LazyCollection
    {
        Gate::forUser($actor)->authorize('admin.users.export');
        $this->audit->recordSensitive('user.catalog_exported', null, $justification);

        $users = User::query();
        if ($ids !== null) {
            $users->whereKey($ids);
        }

        return $users->lazyById(500);
    }
}
