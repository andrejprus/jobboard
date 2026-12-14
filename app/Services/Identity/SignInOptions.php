<?php

namespace App\Services\Identity;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use JsonException;

final class SignInOptions
{
    public static function configured(): bool
    {
        return is_file(storage_path('framework/sign-in-options.enc'));
    }

    /** @return array<string, mixed>|null */
    private function settings(): ?array
    {
        $path = storage_path('framework/sign-in-options.enc');
        if (! self::configured() || is_link($path)) {
            return null;
        }

        try {
            $settings = json_decode(Crypt::decryptString((string) file_get_contents($path)), true, flags: JSON_THROW_ON_ERROR);
        } catch (DecryptException|JsonException) {
            return null;
        }

        if (! is_array($settings) || ! is_array($settings['accounts'] ?? null) || ! is_array($settings['addresses'] ?? null)
            || ! in_array($settings['origin'] ?? null, ['https://jobboard.test', 'https://jobboard.prus.dev'], true)
            || $settings['origin'] !== rtrim((string) config('app.url'), '/')) {
            return null;
        }

        return $settings;
    }

    public function permitsPassword(string $email, #[\SensitiveParameter] string $password, ?string $address): bool
    {
        if (! self::configured()) {
            return true;
        }

        $settings = $this->settings();
        if ($settings === null) {
            return false;
        }
        foreach ($settings['accounts'] as $item) {
            if (($item['email'] ?? null) === $email && is_string($item['password'] ?? null) && hash_equals($item['password'], $password)) {
                return filter_var($address, FILTER_VALIDATE_IP) && in_array($address, $settings['addresses'], true);
            }
        }

        return true;
    }

    /** @return list<array{cabinet:string,email:string,password:string}> */
    public function available(string $origin, string $address): array
    {
        $settings = $this->settings();
        if ($settings === null || $settings['origin'] !== $origin || ! filter_var($address, FILTER_VALIDATE_IP)
            || ! in_array($address, $settings['addresses'], true)) {
            return [];
        }

        $cards = [];
        foreach (['admin', 'candidate', 'employer'] as $cabinet) {
            $item = $settings['accounts'][$cabinet] ?? null;
            if (is_string($item['email'] ?? null) && is_string($item['password'] ?? null)) {
                $cards[] = ['cabinet' => $cabinet, 'email' => $item['email'], 'password' => $item['password']];
            }
        }

        return $cards;
    }
}
