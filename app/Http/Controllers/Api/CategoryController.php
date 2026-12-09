<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Cabinets\NativeReferences;

class CategoryController extends Controller
{
    public function index(): array
    {
        return NativeReferences::choices('categories', 'categories');
    }
}
