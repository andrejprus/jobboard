<?php

namespace App\Http\Resources\Geography;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;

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

    protected function fields(): array
    {
        $labels = $this->labels ?? [];
        $name = $labels[$this->locale] ?? $labels[explode('-', $this->locale)[0]] ?? $this->name;

        return [
            'id' => $this->id,
            'name' => $name,
            'canonical_name' => $this->name,
            'label' => $name,
            'native_name' => $this->native_name,
            'slug' => $this->slug,
            'is_active' => (bool) $this->is_active,
            'sort_order' => $this->sort_order,
            'labels' => (object) $labels,
            'alternate_names' => $this->alternate_names ?? [],
        ];
    }
}
