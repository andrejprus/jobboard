<?php

namespace App\Models\Resumes;

use Illuminate\Database\Eloquent\Model;

final class ResumeWriteRequest extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];
}
