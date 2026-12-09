<?php

namespace App\Models\JobCategories;

use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\Factories\HasFactory;

class Category extends Model
{
    use HasFactory;

    protected $guarded = ['id']; // Allow mass assignment for seeding
}
