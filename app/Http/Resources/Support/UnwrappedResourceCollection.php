<?php

namespace App\Http\Resources\Support;

use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class UnwrappedResourceCollection extends AnonymousResourceCollection
{
    public static $wrap = null;
}
