<?php

namespace App\Http\Requests\Jobs;

use App\Http\Requests\Support\PageRequest;

final class DiscoveryDirectoryRequest extends PageRequest
{
    public function rules(): array
    {
        return parent::rules() + ['directory' => ['sometimes', 'boolean']];
    }
}
