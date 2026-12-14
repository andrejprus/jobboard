<?php

namespace App\Http\Resources\Geography;

use App\Models\Geography\Region;
use App\Support\Geography\GeographyNames;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * @property-read int $id
 * @property-read string $name
 * @property-read string|null $native_name
 * @property-read array<string,string>|null $labels
 * @property-read array<string,string>|null $description_labels
 * @property-read string|null $description
 * @property-read string $slug
 * @property-read bool $is_active
 * @property-read int $sort_order
 * @property-read list<string>|null $alternate_names
 */
abstract class LocationResource extends JsonResource
{
    final public function __construct(mixed $resource, protected readonly string $locale)
    {
        parent::__construct($resource);
    }

    public static function localizedCollection(LengthAwarePaginator $page, string $locale): AnonymousResourceCollection
    {
        return static::collection($page->through(static fn (Model $record) => new static($record, $locale)));
    }

    protected function fields(Request $request, array $editorFields = []): array
    {
        $labels = $this->labels ?? [];
        $descriptions = $this->description_labels ?? [];
        $language = explode('-', $this->locale)[0];
        $name = $this->resource instanceof Region
            ? GeographyNames::regionLabel($this->resource, $this->locale)
            : ($labels[$this->locale] ?? $labels[$language] ?? $this->name);

        return [
            'id' => $this->id,
            'name' => $name,
            'canonical_name' => $this->name,
            'label' => $name,
            'native_name' => $this->native_name,
            'description' => $descriptions[$this->locale] ?? $descriptions[$language] ?? $this->description,
            ...($request->routeIs('audience.admin.geography.*') ? ['canonical_description' => $this->description, ...$editorFields] : []),
            'slug' => $this->slug,
            'is_active' => (bool) $this->is_active,
            'sort_order' => $this->sort_order,
            'labels' => (object) $labels,
            'alternate_names' => $this->alternate_names ?? [],
        ];
    }
}
