<?php

namespace App\Services\ContentManagement;

use Illuminate\Support\Arr;
use Illuminate\View\View;

final readonly class AndroidRelease
{
    public function __construct(private ?string $directory = null) {}

    public function path(): string
    {
        return ($this->directory ?? resource_path('android')).'/jobboard.apk';
    }

    /** @return array{version:string, bytes:int, sha256:string, url:string, filename:string}|null */
    public function details(bool $verify = true): ?array
    {
        $path = $this->path();
        $manifest = dirname($path).'/release.json';
        if (! is_file($path) || is_link($path) || ! is_readable($path) || ! is_file($manifest)) {
            return null;
        }
        $release = json_decode(file_get_contents($manifest), true);
        $version = $release['version'] ?? '';
        if (! is_string($version) || ! preg_match('/^[1-9]\d*\.\d$/D', $version) || ($release['bytes'] ?? null) !== filesize($path)
            || ! preg_match('/^[a-f0-9]{64}$/D', $release['sha256'] ?? '')
            || ($verify && ! hash_equals($release['sha256'], (string) hash_file('sha256', $path)))) {
            return null;
        }

        return [
            'version' => $version, 'bytes' => $release['bytes'], 'sha256' => $release['sha256'],
            'url' => route('web.android.download', absolute: false), 'filename' => "JobBoard-{$version}.apk",
        ];
    }

    public function compose(View $view): void
    {
        // SPA navigation also needs the link when the first request was a different page.
        $details = $this->details(request()->routeIs('web.public.mobile-app'));
        $view->with('androidRelease', $details === null ? null : Arr::only($details, ['url', 'filename', 'version', 'bytes']));
    }
}
