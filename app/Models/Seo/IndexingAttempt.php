<?php

namespace App\Models\Seo;

use Illuminate\Database\Eloquent\Model;

final class IndexingAttempt extends Model
{
    public $timestamps = false;

    protected $fillable = ['indexing_request_id', 'claimed_at'];
}
