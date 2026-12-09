<?php

namespace App\Http\Controllers\JobCategories;

use App\Http\Controllers\Controller;
use App\Queries\JobCategories\NativeReferences;

class CategoryController extends Controller
{
    public function index(NativeReferences $references): array
    {
        return $references->choices('categories', 'categories', app()->getLocale());
    }
}
