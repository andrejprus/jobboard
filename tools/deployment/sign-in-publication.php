<?php

declare(strict_types=1);

use App\Services\Identity\SignInOptions;
use App\Support\Identity\AccountEmail;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;

function publicationProof(string $key, string $address): string
{
    $cards = app(SignInOptions::class)->available(rtrim(config('app.url'), '/'), $address);
    if (array_column($cards, 'cabinet') !== ['admin', 'candidate', 'employer']) {
        throw new RuntimeException('Missing sign-in options');
    }

    return hash_hmac('sha256', json_encode($cards, JSON_THROW_ON_ERROR), $key);
}

// Only a previously paired installation with one direct publishing address can rotate it.
function publishSignInNetwork(array $payload, string $key, array $server): array
{
    $origin = 'https://jobboard.prus.dev';
    $address = $server['REMOTE_ADDR'] ?? '';
    if (! app()->isProduction() || rtrim(config('app.url'), '/') !== $origin
        || ($server['HTTP_HOST'] ?? '') !== 'jobboard.prus.dev' || ($server['HTTPS'] ?? '') !== 'on'
        || isset($server['HTTP_FORWARDED']) || isset($server['HTTP_X_FORWARDED_FOR']) || isset($server['HTTP_X_REAL_IP'])
        || ! filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)
        || ! is_bool($payload['apply'] ?? null) || ! is_string($payload['proof'] ?? null)) {
        throw new RuntimeException('Untrusted publishing network');
    }

    $path = storage_path('framework/sign-in-options.enc');
    if (! is_file($path) || is_link($path)) {
        throw new RuntimeException('Missing sign-in options');
    }
    $original = file_get_contents($path);
    $settings = json_decode(Crypt::decryptString($original), true, flags: JSON_THROW_ON_ERROR);
    $previous = $settings['addresses'][0] ?? null;
    if (! is_string($previous) || $settings['addresses'] !== [$previous]
        || ! hash_equals(publicationProof($key, $previous), $payload['proof'])) {
        throw new RuntimeException('Unpaired sign-in options');
    }
    $options = app(SignInOptions::class);
    $cards = $options->available($origin, $previous);
    if (count($cards) !== 3 || file_get_contents($path) !== $original) {
        throw new RuntimeException('Unpaired sign-in options');
    }
    foreach ($cards as $card) {
        $user = AccountEmail::query($card['email'])->first();
        if (! $user || $user->isBlocked() || $user->cabinet() !== $card['cabinet']
            || ! Hash::check($card['password'], $user->getAuthPassword())) {
            throw new RuntimeException('Sign-in account mismatch');
        }
    }

    if ($payload['apply'] && $previous !== $address) {
        $settings['addresses'] = [$address];
        $encrypted = Crypt::encryptString(json_encode($settings, JSON_THROW_ON_ERROR));
        $pending = tempnam(dirname($path), 'signin-');
        if (! $pending) {
            throw new RuntimeException('Cannot stage network settings');
        }
        try {
            if (dirname($pending) !== realpath(dirname($path)) || ! chmod($pending, 0600)
                || file_put_contents($pending, $encrypted, LOCK_EX) !== strlen($encrypted)
                || file_get_contents($pending) !== $encrypted || is_link($path)
                || file_get_contents($path) !== $original || ! rename($pending, $path)) {
                throw new RuntimeException('Cannot update network settings');
            }
        } finally {
            if (is_file($pending)) {
                unlink($pending);
            }
        }
    }

    return ['complete' => true, 'network_matches' => count($options->available($origin, $address)) === 3];
}
