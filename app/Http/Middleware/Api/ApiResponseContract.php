<?php

namespace App\Http\Middleware\Api;

use App\Http\Responses\ApiContract;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ApiResponseContract
{
    public function handle(Request $request, Closure $next): Response
    {
        return ApiContract::apply($request, $next($request));
    }
}
