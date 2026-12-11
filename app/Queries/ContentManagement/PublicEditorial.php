<?php

namespace App\Queries\ContentManagement;

use App\Models\ContentManagement\EditorialPublication;
use Illuminate\Database\Eloquent\Builder;

final class PublicEditorial
{
    public const COLLECTIONS = ['blog', 'career-advice'];

    /** @return Builder<EditorialPublication> */
    public function published(string $collection): Builder
    {
        return EditorialPublication::query()->where('slug', 'like', $collection.'-%')
            ->whereNotNull('published_at')->where('published_at', '<=', now())
            ->where('title', '<>', '')->where('body', '<>', '');
    }

    public function url(string $collection, string $contentSlug): string
    {
        return route('web.public.editorial', ['collection' => $collection, 'slug' => substr($contentSlug, strlen($collection) + 1)], absolute: false);
    }
}
