<?php

namespace App\Models\Moderation;

use Illuminate\Database\Eloquent\Model;

final class ReportAssignment extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'report_id';

    protected $fillable = ['assignee_id', 'priority'];
}
