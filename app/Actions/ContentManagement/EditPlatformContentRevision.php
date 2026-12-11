<?php

namespace App\Actions\ContentManagement;

use App\Enums\TranslationManagement\TranslationStatus;
use App\Enums\TranslationManagement\TranslationTransition;
use App\Exceptions\ApiProblem;
use App\Models\ContentManagement\PlatformContentRevision;
use App\Models\Localization\ManagedLocale;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use App\Services\ContentManagement\PlatformContentRevisions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class EditPlatformContentRevision
{
    public function __construct(private PlatformContentRevisions $revisions, private AuditLogger $audit) {}

    public function save(User $actor, string $slug, string $locale, int $expected, string $title, string $body, ?array $document): PlatformContentRevision
    {
        return DB::transaction(function () use ($actor, $slug, $locale, $expected, $title, $body, $document) {
            abort_unless(ManagedLocale::query()->where('code', $locale)->exists(), 404);
            $current = $this->latest($slug, $locale, $expected);
            $encoded = $document === null ? null : json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            if ($current === null) {
                $this->revisions->project($slug, $locale, $title, $body, $encoded, publish: false);
            }
            $revision = $this->revisions->append($actor, $slug, $locale, $expected + 1, TranslationStatus::Draft, $title, $body, $encoded);
            $this->audit->record('content.drafted', null, ['slug' => $slug, 'locale' => $locale, 'version' => $revision->version]);

            return $revision;
        }, 3);
    }

    public function transition(User $actor, string $slug, string $locale, TranslationTransition $transition, int $expected, ?int $restore): PlatformContentRevision
    {
        if ($transition !== TranslationTransition::Review) {
            Gate::forUser($actor)->authorize($transition->permission()->value);
        }

        return DB::transaction(function () use ($actor, $slug, $locale, $transition, $expected, $restore) {
            $current = $this->latest($slug, $locale, $expected);
            abort_if($current === null, 404);
            ApiProblem::unless($current->status->can($transition), 409, 'translations.errors.transition');
            $status = match ($transition) {
                TranslationTransition::Review => TranslationStatus::NeedsReview,
                TranslationTransition::Approve => TranslationStatus::Approved,
                TranslationTransition::Reject => TranslationStatus::Rejected,
                TranslationTransition::Publish => TranslationStatus::Published,
                TranslationTransition::Restore => TranslationStatus::Draft,
                default => throw ApiProblem::translated(409, 'translations.errors.transition'),
            };
            $input = $transition === TranslationTransition::Restore
                ? $this->revisions->forLocale($slug, $locale)->where('version', $restore)->firstOrFail()
                : $current;
            $revision = $this->revisions->append($actor, $slug, $locale, $expected + 1, $status, $input->title, $input->body, $input->body_document);
            if ($status === TranslationStatus::Published) {
                $this->revisions->project($slug, $locale, $input->title, $input->body, $input->body_document, publish: true);
            }
            $this->audit->record('content.'.$transition->value, null, ['slug' => $slug, 'locale' => $locale, 'version' => $revision->version]);

            return $revision;
        }, 3);
    }

    private function latest(string $slug, string $locale, int $expected): ?PlatformContentRevision
    {
        $current = $this->revisions->forLocale($slug, $locale)->latest('version')->lockForUpdate()->first();
        ApiProblem::unless(($current?->version ?? 0) === $expected, 409, 'translations.errors.revision_conflict');

        return $current;
    }
}
