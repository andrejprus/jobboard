<?php

namespace App\Http\Controllers\Jobs\Web;

use App\Models\Jobs\JobListing;
use App\Queries\Jobs\JobQuery;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class OfflineJobPageController
{
    public function __invoke(Request $request, JobQuery $query): Response
    {
        $snapshot = $request->routeIs('web.pwa.jobs');
        $generatedAt = now();
        $jobs = $snapshot ? $query->offlineSnapshot()->map(static fn (JobListing $job): array => [
            'title' => $job->title,
            'slug' => $job->slug,
            'company' => $job->company?->name,
            'location' => $job->city ?: $job->country,
        ])->all() : [];

        $response = response()->view('pwa.offline', compact('snapshot', 'generatedAt', 'jobs'))->withHeaders([
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
            'Vary' => 'Accept-Language, Cookie, Authorization',
        ]);
        if (! $request->headers->has('Cookie') && ! $request->headers->has('Authorization')
            && $request->cookies->count() === 0 && ! $request->hasSession()) {
            $response->headers->set('Cache-Control', 'public, max-age=0, must-revalidate');
            $response->headers->set('X-JobBoard-Pwa', $snapshot ? 'jobs-v1' : 'offline-v1');
            if ($snapshot) {
                $response->headers->set('X-JobBoard-Snapshot-Expiry', $generatedAt->copy()->addDay()->toIso8601String());
            }
        }

        return $response;
    }
}
