<?php

namespace App\Http\Controllers\JobCategories;

use App\Http\Controllers\Controller;
use App\Http\Resources\JobCategories\NativeReferenceResource;
use App\Http\Resources\Support\UnwrappedResourceCollection;
use App\Queries\JobCategories\NativeReferences;

class CategoryController extends Controller
{
    public function index(NativeReferences $references): UnwrappedResourceCollection
    {
        return new UnwrappedResourceCollection(collect($references->choices('categories', 'categories', app()->getLocale())), NativeReferenceResource::class);
    }
}
