<?php

namespace App\Actions\ContentManagement;

use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use stdClass;

final class SavePlatformContent
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(string $slug, string $locale, array $data): stdClass
    {
        abort_unless(DB::table('managed_languages')->where('code', $locale)->exists(), 404);

        return DB::transaction(function () use ($data, $slug, $locale) {
            DB::table('platform_content')->upsert([[
                'slug' => $slug, 'locale' => $locale, 'title' => $data['title'], 'body' => $data['body'],
                'body_document' => $data['body_document'] === null ? null : json_encode($data['body_document'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'published_at' => $data['published'] ? now() : null, 'created_at' => now(), 'updated_at' => now(),
            ]], ['slug', 'locale'], ['title', 'body', 'body_document', 'published_at', 'updated_at']);
            $this->audit->record('content.saved', null, ['slug' => $slug, 'locale' => $locale, 'published' => $data['published']]);

            return DB::table('platform_content')->where(['slug' => $slug, 'locale' => $locale])->firstOrFail();
        }, 3);
    }
}
