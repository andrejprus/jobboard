<?php

namespace App\Actions\Jobs;

use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobFormDetails;

final class IndexJobCertifications
{
    public function execute(JobFormDetails $details, bool $force = false): void
    {
        $selected = $this->selections($details->data);
        if (! $force && $selected === $this->selections($details->getOriginal('data'))) {
            return;
        }
        $ids = $selected === [] ? [] : ReferenceEntry::query()->where('kind', 'certifications')
            ->whereKey(array_keys($selected))->pluck('id')->all();
        $details->certifications()->sync(array_intersect_key($selected, array_flip($ids)));
        $details->unsetRelation('certifications')->unsetRelation('visibleCertifications');
    }

    /** @return array<int, array{required: bool}> */
    private function selections(?array $data): array
    {
        $result = [];
        foreach (['preferred_certification_ids' => false, 'required_certification_ids' => true] as $field => $required) {
            foreach ($data[$field] ?? [] as $id) {
                if (is_int($id) || (is_string($id) && ctype_digit($id))) {
                    $result[(int) $id] = ['required' => $required];
                }
            }
        }

        return $result;
    }
}
