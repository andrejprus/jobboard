<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Cabinets\NativeReferences;

class JobTypeController extends Controller
{
    public function index(): array
    {
        return NativeReferences::choices('job_types', 'employment_types');
    }
}
