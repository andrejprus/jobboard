<?php

namespace App\Actions\Seo\Admin;

use App\Exceptions\ApiProblem;
use App\Models\Seo\SeoLandingPage;
use App\Models\Seo\SeoMetadata;
use App\Models\Seo\SeoRedirect;
use App\Models\Seo\SeoSetting;
use App\Models\Seo\SeoTemplate;
use App\Models\Users\User;
use App\Policies\Seo\SeoPolicy;
use App\Services\Seo\PublicSeoPaths;
use App\Services\Seo\SeoConfiguration;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final readonly class SaveSeoDocument
{
    public function __construct(private SeoPolicy $policy, private SeoRevisionHistory $history, private PublicSeoPaths $paths) {}

    public function __invoke(User $actor, string $section, array $fields, ?int $id, ?int $version): Model
    {
        abort_unless($this->policy->manage($actor), 403);
        $model = SeoConfiguration::DOCUMENTS[$section];
        try {
            return DB::transaction(function () use ($actor, $section, $fields, $model, $id, $version): Model {
                $document = $id === null ? new $model : $model::query()->lockForUpdate()->findOrFail($id);
                ApiProblem::when($document->exists && $document->version !== $version, 409, 'seo_admin.errors.stale');
                $before = $document->exists ? $this->history->state($document) : [];
                $this->fill($document, $section, $fields);
                if ($document->exists && ! $document->isDirty()) {
                    return $document;
                }

                $document->version = ($document->version ?? 0) + 1;
                $document->save();
                $document->refresh();
                $this->history->record($actor, $section, $document, $id === null ? 'created' : 'updated',
                    $before, $this->history->state($document));

                return $document;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ApiProblem::translated(409, 'seo_admin.errors.duplicate');
        }
    }

    private function fill(Model $document, string $section, array $fields): void
    {
        $dataKeys = match ($section) {
            'settings' => SeoConfiguration::SETTINGS_FIELDS,
            'templates' => SeoConfiguration::TEMPLATE_FIELDS,
            'metadata' => SeoConfiguration::METADATA_FIELDS,
            default => [],
        };
        $identity = Arr::only($fields, array_diff($document->getFillable(), ['data', 'approved', 'published_at', 'version']));
        $document->fill($identity);
        if ($document instanceof SeoSetting || $document instanceof SeoTemplate || $document instanceof SeoMetadata) {
            $document->data = [...($document->data ?? []), ...Arr::only($fields, $dataKeys)];
        }
        if ($document instanceof SeoMetadata) {
            ApiProblem::unless($this->paths->targetExists($document->path, $document->locale), 409, 'seo_admin.errors.target_missing');
            $canonical = $document->data['canonical_path'] ?? null;
            ApiProblem::when($canonical !== null && ! $this->paths->targetExists($canonical, $document->locale),
                409, 'seo_admin.errors.target_missing');
        }
        if ($document instanceof SeoLandingPage && $document->exists) {
            ApiProblem::when($document->published_at !== null && $document->isDirty(['slug', 'locale']), 409, 'seo_admin.errors.published_identity');
            if ($document->isDirty()) {
                $document->approved = false;
            }
        }
        if ($document instanceof SeoRedirect) {
            $this->validateRedirect($document);
        }
    }

    private function validateRedirect(SeoRedirect $redirect): void
    {
        ApiProblem::when(strcasecmp($redirect->source_path, $redirect->target_path) === 0, 409, 'seo_admin.errors.redirect_chain');
        ApiProblem::unless(PublicSeoPaths::supports($redirect->source_path) && PublicSeoPaths::supports($redirect->target_path),
            409, 'seo_admin.errors.target_missing');
        if (! $redirect->enabled) {
            return;
        }
        $chain = SeoRedirect::query()->where('enabled', true)
            ->when($redirect->exists, fn (Builder $query) => $query->whereKeyNot($redirect->getKey()))
            ->where(fn (Builder $query) => $query
                ->where('source_path', $redirect->target_path)->orWhere('target_path', $redirect->source_path))
            ->lockForUpdate()->first(['id']);
        ApiProblem::when($chain !== null, 409, 'seo_admin.errors.redirect_chain');
        ApiProblem::unless($this->paths->targetExists($redirect->target_path), 409, 'seo_admin.errors.target_missing');
    }
}
