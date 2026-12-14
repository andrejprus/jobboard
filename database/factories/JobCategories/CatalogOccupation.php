<?php

namespace Database\Factories\JobCategories;

use App\Models\JobCategories\ReferenceEntry;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Support\Collection;
use RuntimeException;

/** A single catalog selection shared by job, candidate and resume fixtures. */
final readonly class CatalogOccupation
{
    private function __construct(public string $name, public array $ids, public array $codes) {}

    /** @param list<string> $codes
     * @return Collection<array-key,self>
     */
    public static function load(array $codes): Collection
    {
        $choices = ReferenceEntry::query()->fromLpk()->where('kind', 'professions')
            ->whereIn('code', array_values(array_unique($codes)))->where('active', true)->withoutInactiveAncestors()
            ->with(['parent:id,code,parent_id', 'parent.parent:id,code,native_id'])
            ->get(['id', 'parent_id', 'name', 'code', 'labels'])->keyBy('code')
            ->map(static function (ReferenceEntry $profession): self {
                $branch = $profession->parent;
                $category = $branch->parent;

                return new self(ReferenceCatalog::label($profession, 'en'), [
                    'category_id' => $category->native_id, 'subcategory_id' => $branch->id, 'profession_id' => $profession->id,
                ], [
                    'category_key' => $category->code, 'subcategory_code' => $branch->code, 'profession_code' => $profession->code,
                ]);
            });

        return $choices;
    }

    public static function find(string $code): self
    {
        return self::load([$code])->get($code) ?? throw new RuntimeException("LPK: $code");
    }

    public function profile(): array
    {
        return [...$this->codes, 'headline' => $this->name,
            'job_preferences' => [
                'job_search_status' => 'active_search',
                'desired_categories' => [$this->ids['category_id']],
                'desired_subcategory_codes' => [$this->codes['subcategory_code']],
                'desired_profession_codes' => [$this->codes['profession_code']],
            ]];
    }
}
