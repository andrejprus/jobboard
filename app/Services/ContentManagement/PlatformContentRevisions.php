<?php

namespace App\Services\ContentManagement;

use App\Enums\TranslationManagement\TranslationStatus;
use App\Models\ContentManagement\PlatformContentRevision;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

final class PlatformContentRevisions
{
    /** @return Builder<PlatformContentRevision> */
    public function forLocale(string $slug, string $locale): Builder
    {
        return PlatformContentRevision::query()->where(compact('slug', 'locale'));
    }

    public function append(User $actor, string $slug, string $locale, int $version, TranslationStatus $status, string $title, string $body, ?string $document): PlatformContentRevision
    {
        $revision = new PlatformContentRevision;
        $revision->forceFill([
            'slug' => $slug, 'locale' => $locale, 'version' => $version, 'status' => $status,
            'title' => $title, 'body' => $body, 'body_document' => $document, 'actor_id' => $actor->id,
            'published_at' => $status === TranslationStatus::Published ? now() : null,
        ])->save();

        return $revision;
    }

    public function project(string $slug, string $locale, string $title, string $body, ?string $document, bool $publish): stdClass
    {
        DB::table('platform_content')->upsert([[
            'slug' => $slug, 'locale' => $locale, 'title' => $title, 'body' => $body, 'body_document' => $document,
            'published_at' => $publish ? now() : null, 'created_at' => now(), 'updated_at' => now(),
        ]], ['slug', 'locale'], ['title', 'body', 'body_document', 'published_at', 'updated_at']);

        return DB::table('platform_content')->where(compact('slug', 'locale'))->firstOrFail();
    }
}
