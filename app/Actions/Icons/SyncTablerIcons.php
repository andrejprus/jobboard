<?php

namespace App\Actions\Icons;

use App\Models\Icons\IconEntry;
use App\Support\Icons\TablerIconCatalog;

final class SyncTablerIcons
{
    public function __invoke(bool $preserveSettings = false): int
    {
        $manifest = TablerIconCatalog::manifest();
        $entry = new IconEntry;

        return $entry->getConnection()->transaction(function () use ($manifest, $entry, $preserveSettings): int {
            $existing = $entry->newQuery()->where('library', TablerIconCatalog::LIBRARY)->get()->keyBy('code');
            $rows = [];
            foreach ($manifest['icons'] as $icon) {
                unset($icon['id']);
                $current = $existing->pull($icon['code']);
                if ($preserveSettings && $current !== null) {
                    $icon['is_active'] = $current->getAttribute('is_active');
                    $icon['sort_order'] = $current->getAttribute('sort_order');
                }
                $row = $entry->newInstance()->fill($icon);
                if ($current !== null && ! $current->fill($icon)->isDirty()) {
                    continue;
                }
                $rows[] = $row->getAttributes();
            }
            foreach (array_chunk($rows, 60) as $batch) {
                $entry->newQuery()->upsert($batch, ['code']);
            }
            $entry->newQuery()->whereKey($existing->modelKeys())->where('is_active', true)->update(['is_active' => false]);

            return count($rows);
        }, attempts: 5);
    }
}
