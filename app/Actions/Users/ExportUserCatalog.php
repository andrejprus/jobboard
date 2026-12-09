<?php

namespace App\Actions\Users;

use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\LazyCollection;

final readonly class ExportUserCatalog
{
    public function __construct(private AuditLogger $audit) {}

    /** @return LazyCollection<int, User> */
    public function handle(User $actor, string $justification): LazyCollection
    {
        Gate::forUser($actor)->authorize('admin.users.export');
        $this->audit->recordSensitive('user.catalog_exported', null, $justification);

        return User::query()->lazyById(500);
    }
}
