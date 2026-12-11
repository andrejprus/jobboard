<?php

namespace App\Services\Seo\Indexing;

use Illuminate\Support\Facades\Http;
use OpenSSLAsymmetricKey;

final class GoogleServiceAccount
{
    public const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    /** @var array<string, array{token: string, expires_at: int}> */
    private array $tokens = [];

    public function configured(mixed $path): bool
    {
        return $this->credential($path) !== null;
    }

    public function forget(string $scope, string $path): void
    {
        unset($this->tokens[$scope.'|'.$path]);
    }

    public function token(string $scope, mixed $path): string|IndexingDelivery
    {
        if (! is_string($path)) {
            return new IndexingDelivery(null, 'google_credentials_invalid');
        }
        $key = $scope.'|'.$path;
        $now = now()->getTimestamp();
        $cached = $this->tokens[$key] ?? null;
        if ($cached !== null && $cached['expires_at'] > $now + 30) {
            return $cached['token'];
        }
        $credential = $this->credential($path);
        if ($credential === null) {
            return new IndexingDelivery(null, 'google_credentials_invalid');
        }

        $header = $this->base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'], JSON_THROW_ON_ERROR));
        $claims = $this->base64Url(json_encode([
            'iss' => $credential['email'], 'scope' => $scope, 'aud' => self::TOKEN_URL, 'iat' => $now, 'exp' => $now + 3300,
        ], JSON_THROW_ON_ERROR));
        $message = $header.'.'.$claims;
        if (! @openssl_sign($message, $signature, $credential['key'], OPENSSL_ALGO_SHA256)) {
            return new IndexingDelivery(null, 'google_credentials_invalid');
        }
        $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(8)->withOptions(['verify' => true])
            ->asForm()->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $message.'.'.$this->base64Url($signature),
            ]);
        if ($response->status() !== 200) {
            return GoogleIndexingClient::failure($response, 'google_token_rejected');
        }

        $token = $response->json('access_token');
        $life = filter_var($response->json('expires_in'), FILTER_VALIDATE_INT);
        $type = $response->json('token_type');
        if (! is_string($token) || preg_match('/\A[\x21-\x7e]{1,8192}\z/', $token) !== 1 || $life === false || $life < 1
            || ! is_string($type) || strcasecmp($type, 'Bearer') !== 0) {
            return new IndexingDelivery(200, 'google_token_invalid', true);
        }
        $this->tokens[$key] = ['token' => $token, 'expires_at' => $now + min(3600, $life)];

        return $token;
    }

    /** @return array{email: string, key: OpenSSLAsymmetricKey}|null */
    private function credential(mixed $path): ?array
    {
        if (! is_string($path) || ! is_file($path) || ! is_readable($path)) {
            return null;
        }
        $json = @file_get_contents($path, length: 65537);
        if ($json === false || strlen($json) > 65536) {
            return null;
        }
        $data = json_decode($json, true, depth: 8);
        $email = $data['client_email'] ?? null;
        $private = $data['private_key'] ?? null;
        if (($data['type'] ?? null) !== 'service_account' || ! is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || ! is_string($private) || ($key = @openssl_pkey_get_private($private)) === false
            || (openssl_pkey_get_details($key)['type'] ?? null) !== OPENSSL_KEYTYPE_RSA) {
            return null;
        }

        return ['email' => $email, 'key' => $key];
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
