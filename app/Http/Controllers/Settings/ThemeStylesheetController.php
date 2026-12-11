<?php

namespace App\Http\Controllers\Settings;

use App\Queries\Settings\Theme\ReadPublishedTheme;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ThemeStylesheetController
{
    public function __invoke(Request $request, ReadPublishedTheme $theme): Response
    {
        $css = $theme->handle()->css();
        $response = response($css, 200, [
            'Content-Type' => 'text/css; charset=UTF-8',
            'Cache-Control' => 'public, no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setEtag(hash('sha256', $css));
        $response->isNotModified($request);

        return $response;
    }
}
