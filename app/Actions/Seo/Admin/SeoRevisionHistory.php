<?php

namespace App\Actions\Seo\Admin;

use App\Models\Seo\SeoRevision;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Model;

final class SeoRevisionHistory
{
    public function state(Model $document): array
    {
        return array_intersect_key($document->attributesToArray(), array_flip([
            ...$document->getFillable(), 'published_indexable',
        ]));
    }

    public function record(User $actor, string $section, Model $document, string $operation, array $before, array $after): void
    {
        $changes = [];
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $field) {
            $old = $before[$field] ?? null;
            $new = $after[$field] ?? null;
            if ($old !== $new) {
                $changes[$field] = ['before' => $old, 'after' => $new];
            }
        }
        SeoRevision::query()->create([
            'section' => $section, 'record_id' => $document->getKey(), 'actor_id' => $actor->getKey(),
            'operation' => $operation, 'changes' => $changes,
        ]);
    }
}
