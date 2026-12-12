<?php

namespace App\Actions\JobCategories;

use App\Services\Audit\AuditLogger;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Support\Facades\DB;

final readonly class WriteReference
{
    public function __construct(private ReferenceCatalog $catalog, private AuditLogger $audit) {}

    public function run(string $kind, ?int $entry, array $data): object
    {
        return DB::transaction(function () use ($data, $kind, $entry): object {
            $record = $this->catalog->write($kind, $entry, $data);
            $this->audit->record($entry === null ? 'reference.created' : 'reference.updated', null, [
                'kind' => $kind, 'entry_id' => $record->id, 'registry_id' => $record->registry_id, 'changes' => array_keys($data),
            ]);

            return $record;
        }, 3);
    }
}
