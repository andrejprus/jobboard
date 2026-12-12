<?php

namespace App\Actions\ContentManagement;

use App\Enums\Localization\TranslationPermission;
use App\Enums\TranslationManagement\TranslationStatus;
use App\Models\ContentManagement\EditorialPublication;
use App\Models\ContentManagement\PlatformContentRevision;
use App\Models\Localization\ManagedLocale;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Services\ContentManagement\PlatformContentRevisions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use stdClass;

final class SavePlatformContent
{
    public function __construct(private readonly AuditLogger $audit, private readonly PlatformContentRevisions $revisions) {}

    public function handle(User $actor, string $slug, string $locale, array $data): stdClass
    {
        abort_unless(ManagedLocale::query()->where('code', $locale)->exists(), 404);

        return DB::transaction(function () use ($actor, $data, $slug, $locale) {
            if ($data['published'] || EditorialPublication::query()->where(compact('slug', 'locale'))->whereNotNull('published_at')->exists()) {
                Gate::forUser($actor)->authorize(TranslationPermission::Publish->value);
            }
            $document = $data['body_document'] === null ? null : json_encode($data['body_document'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $record = $this->revisions->project($slug, $locale, $data['title'], $data['body'], $document, $data['published']);
            if (Schema::hasTable((new PlatformContentRevision)->getTable())) {
                $version = $this->revisions->forLocale($slug, $locale)->latest('version')->value('version') ?? 0;
                $status = $data['published'] ? TranslationStatus::Published : TranslationStatus::Draft;
                $this->revisions->append($actor, $slug, $locale, $version + 1, $status, $data['title'], $data['body'], $document);
            }
            $this->audit->record('content.saved', null, ['slug' => $slug, 'locale' => $locale, 'published' => $data['published']]);

            return $record;
        }, 3);
    }
}
