<?php

namespace App\Http\Controllers\Settings\Admin;

use App\Actions\Settings\Sections\UpdateJobDetailSections;
use App\Http\Requests\Settings\Sections\UpdateJobDetailSectionsRequest;
use App\Http\Resources\Settings\Sections\JobDetailSectionsResource;
use App\Queries\Settings\Sections\ReadJobDetailSections;

final class JobDetailSectionsController
{
    public function show(ReadJobDetailSections $sections): JobDetailSectionsResource
    {
        return new JobDetailSectionsResource($sections->handle());
    }

    public function update(UpdateJobDetailSectionsRequest $request, UpdateJobDetailSections $sections): JobDetailSectionsResource
    {
        return new JobDetailSectionsResource($sections->handle($request->layout()));
    }
}
