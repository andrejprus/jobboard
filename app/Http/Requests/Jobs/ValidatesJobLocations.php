<?php

namespace App\Http\Requests\Jobs;

use App\Filters\Geography\LocationFilters;
use Illuminate\Validation\Validator;

trait ValidatesJobLocations
{
    private array $location;

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty()) {
                $filters = $validator->validated();
                $this->location = LocationFilters::resolve($filters);
                $this->validateSearchOptions($validator, $filters, $this->location);
            }
        }];
    }

    public function location(): array
    {
        return $this->location;
    }
}
