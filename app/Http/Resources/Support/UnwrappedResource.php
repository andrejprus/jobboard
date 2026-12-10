<?php

namespace App\Http\Resources\Support;

use Illuminate\Http\Resources\Json\JsonResource;

abstract class UnwrappedResource extends JsonResource
{
    public static $wrap = null;
}
