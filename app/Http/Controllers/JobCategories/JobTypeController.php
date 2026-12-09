<?php

namespace App\Http\Controllers\JobCategories;

use App\Http\Controllers\Controller;
use App\Queries\JobCategories\NativeReferences;

class JobTypeController extends Controller
{
    public function index(NativeReferences $references): array
    {
        return $references->choices('job_types', 'employment_types', app()->getLocale());
    }
}
