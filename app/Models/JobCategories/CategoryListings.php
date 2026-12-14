<?php

namespace App\Models\JobCategories;

use App\Models\Jobs\JobListing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Read all postings in a category without counting a redundant secondary
 * assignment twice. Changes go through the listing and its validated form.
 *
 * @template TParent of Category|ReferenceEntry
 *
 * @extends Relation<JobListing, TParent, Collection<int, JobListing>>
 */
final class CategoryListings extends Relation
{
    /** @param TParent $category */
    public function __construct(Category|ReferenceEntry $category, private readonly string $localKey)
    {
        parent::__construct(JobListing::query(), $category);
    }

    public function addConstraints(): void
    {
        if (self::$constraints) {
            $id = $this->parent->getAttribute($this->localKey);
            $this->query->inJobCategories($id === null ? [] : [(int) $id]);
        }
    }

    public function addEagerConstraints(array $models): void
    {
        $ids = array_values(array_filter($this->getKeys($models, $this->localKey)));
        $this->query->inJobCategories($ids)->with('additionalCategories:id');
    }

    public function initRelation(array $models, $relation): array
    {
        foreach ($models as $model) {
            $model->setRelation($relation, $this->related->newCollection());
        }

        return $models;
    }

    public function match(array $models, Collection $results, $relation): array
    {
        $jobs = [];
        foreach ($results as $listing) {
            $ids = [$listing->category_id, ...$listing->additionalCategories->modelKeys()];
            foreach (array_unique($ids) as $id) {
                $jobs[$id][] = $listing;
            }
        }
        foreach ($models as $model) {
            $id = $model->getAttribute($this->localKey);
            $model->setRelation($relation, $this->related->newCollection($jobs[$id] ?? []));
        }

        return $models;
    }

    public function getResults(): Collection
    {
        return $this->query->get();
    }

    public function getRelationExistenceQuery(Builder $query, Builder $parentQuery, $columns = ['*']): Builder
    {
        $category = $parentQuery->getModel()->qualifyColumn($this->localKey);
        $additional = JobCategoryLink::query()->whereColumn('category_id', $category)->select('job_id');

        return $query->select($columns)->where(fn (Builder $listings) => $listings
            ->whereColumn($this->related->qualifyColumn('category_id'), $category)
            ->orWhereIn($this->related->getQualifiedKeyName(), $additional));
    }
}
