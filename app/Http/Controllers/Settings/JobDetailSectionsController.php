<?php

namespace App\Http\Controllers\Settings;

use App\Http\Resources\Settings\Sections\PublicJobDetailSectionsResource;
use App\Queries\Settings\Sections\ReadJobDetailSections;

final class JobDetailSectionsController
{
    public function __invoke(ReadJobDetailSections $sections): PublicJobDetailSectionsResource
    {
        return new PublicJobDetailSectionsResource($sections->handle());
    }
}
