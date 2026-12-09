<?php

namespace App\Models\SavedSearches;

use Illuminate\Database\Eloquent\Model;

class SavedSearch extends Model
{
    protected $table = 'candidate_saved_searches';

    protected $fillable = ['user_id', 'title', 'filters'];

    protected function casts(): array
    {
        return ['filters' => 'array'];
    }
}
