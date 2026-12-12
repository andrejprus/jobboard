<?php

namespace App\Http\Responses;

use Symfony\Component\HttpFoundation\StreamedResponse;

final class ProfileCoverImage
{
    public static function respond(string $path, ?int $width): StreamedResponse
    {
        $variant = $width === null ? null : ImageVariant::webp($path, $width);
        $response = $variant ?? PrivateFileResponse::inline($path, 'image/webp');
        $response->headers->set('Cross-Origin-Resource-Policy', 'same-origin');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
