<?php

namespace App\Http\Requests\Administration;

use App\Models\JobCategories\ReferenceEntry;
use App\Rules\Fields;

trait FiltersByReference
{
    public function authorize(): bool
    {
        return ! $this->has('reference_id') || $this->user()?->can('admin.references') === true;
    }

    protected function referenceFilter(): array
    {
        return ['reference_id' => Fields::id()->sometimes()->exists(ReferenceEntry::class, 'id')];
    }
}
