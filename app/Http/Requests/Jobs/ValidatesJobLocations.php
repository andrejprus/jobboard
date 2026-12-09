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
                $this->location = LocationFilters::resolve($validator->validated());
            }
        }];
    }

    public function location(): array
    {
        return $this->location;
    }
}
