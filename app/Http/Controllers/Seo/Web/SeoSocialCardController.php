<?php

namespace App\Http\Controllers\Seo\Web;

use App\Http\Requests\Seo\SocialCardRequest;
use App\Services\Seo\SeoService;
use App\Services\Seo\Social\SocialCard;
use App\Services\Seo\Social\SocialCardProbe;
use App\Services\Seo\Social\SocialCards;
use App\Support\PublicPage;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request as RequestFacade;
use Symfony\Component\HttpFoundation\Response;

final class SeoSocialCardController
{
    public function __invoke(SocialCardRequest $request, string $fingerprint, Kernel $kernel, SocialCards $cards): Response
    {
        $card = $this->currentCard($request, $kernel);
        if ($card === null || ! hash_equals($card->fingerprint(), $fingerprint)) {
            $cards->discard($request->sourcePath(), $request->sourceLocale(), $fingerprint);
            abort(404, headers: SocialCardRequest::NO_STORE_HEADERS);
        }

        $headers = ['Content-Type' => 'image/png', 'X-Content-Type-Options' => 'nosniff'];
        $cachedResponse = response('', 200, [...$headers, 'Cache-Control' => 'public, max-age=0, must-revalidate']);
        $cachedResponse->setEtag($fingerprint);
        if ($cachedResponse->isNotModified($request) || $request->isMethod('HEAD')) {
            return $cachedResponse;
        }

        $png = $cards->png($card);
        if ($png === null) {
            return response()->file(public_path(ltrim(SeoService::SHARE_IMAGE, '/')), [...$headers, ...SocialCardRequest::NO_STORE_HEADERS]);
        }

        return $cachedResponse->setContent($png);
    }

    private function currentCard(SocialCardRequest $request, Kernel $kernel): ?SocialCard
    {
        $application = app();
        $outer = $application['request'];
        $outerLocale = $application->getLocale();
        $sessionDriver = config('session.driver');
        $userResolver = Auth::userResolver();
        $probe = new SocialCardProbe;
        $path = $request->sourcePath();
        $locale = $request->sourceLocale();
        $guest = Request::create(PublicPage::absoluteUrl($path).'?'.http_build_query(['lang' => $locale]));
        $guest->attributes->set(SocialCardProbe::class, $probe);
        $guest->headers->set('Accept', 'text/html');
        $guest->headers->set('Accept-Language', $locale);

        try {
            Auth::resolveUsersUsing(static fn () => null);
            config(['session.driver' => 'array']);
            $response = $kernel->handle($guest);
        } finally {
            $application->instance('request', $outer);
            $application->setLocale($outerLocale);
            RequestFacade::clearResolvedInstance('request');
            Auth::resolveUsersUsing($userResolver);
            config(['session.driver' => $sessionDriver]);
        }

        return $response->isOk() && $probe->card?->locale === $locale && $probe->card->path === $path ? $probe->card : null;
    }
}
