<?php

namespace App\Http\Controllers\Integrations;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class OpenApiController
{
    public function __invoke(): BinaryFileResponse
    {
        return response()->file(base_path('resources/contracts/openapi.json'), [
            'Content-Type' => 'application/vnd.oai.openapi+json',
        ]);
    }
}
