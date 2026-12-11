<?php

namespace App\Actions\Avatars\Admin;

use App\Exceptions\ApiProblem;
use App\Services\Avatars\TablerAvatarCatalog;
use DomainException;

final readonly class SyncTablerAvatars
{
    public function __construct(private TablerAvatarCatalog $catalog) {}

    public function __invoke(bool $dryRun): array
    {
        try {
            return [...$this->catalog->import($dryRun), 'dry_run' => $dryRun];
        } catch (DomainException) {
            throw ApiProblem::translated(409, 'avatar_media.catalog_unavailable');
        }
    }
}
