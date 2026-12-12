<?php

namespace App\Actions\Icons;

use App\Models\Icons\IconEntry;
use App\Support\Icons\LucideIconCatalog;

final class SyncLucideIcons
{
    public function __invoke(bool $preserveSettings = true): int
    {
        $manifest = LucideIconCatalog::manifest();
        $entry = new IconEntry;

        return $entry->getConnection()->transaction(function () use ($manifest, $entry, $preserveSettings): int {
            $existing = $entry->newQuery()->where('library', LucideIconCatalog::LIBRARY)
                ->whereIn('code', array_column($manifest['icons'], 'code'))->get()->keyBy('code');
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
            $retired = $entry->newQuery()->available()->whereNotIn('code', array_column($manifest['icons'], 'code'))
                ->update(['is_active' => false]);

            return count($rows) + $retired;
        }, attempts: 5);
    }
}
