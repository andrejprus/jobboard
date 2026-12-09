<?php

namespace App\Http\Requests\Applications;

use App\Http\Requests\Support\PageRequest;
use App\Rules\Fields;

final class ApplicationIndexRequest extends PageRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'job_id' => Fields::id()->sometimes()->required()];
    }
}
