<?php

namespace App\Http\Controllers\JobCategories;

use App\Http\Controllers\Controller;
use App\Http\Resources\JobCategories\NativeReferenceResource;
use App\Http\Resources\Support\UnwrappedResourceCollection;
use App\Models\JobCategories\JobType;
use App\Queries\JobCategories\NativeReferences;

class JobTypeController extends Controller
{
    public function index(NativeReferences $references): UnwrappedResourceCollection
    {
        return new UnwrappedResourceCollection(collect($references->choices(JobType::class, app()->getLocale())), NativeReferenceResource::class);
    }
}
