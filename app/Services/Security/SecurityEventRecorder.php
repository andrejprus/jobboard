<?php

namespace App\Services\Security;

use App\Enums\Security\SecurityEventType;

use App\Models\Security\SecurityEvent;
use App\Models\Users\User;
use App\Support\Audit\MetaSanitizer;
use Illuminate\Http\Request;

/**
 * Records authentication and account events (`security_events`) with the address and user agent of the
 * current request. It never stores credentials: callers pass the attempted e-mail address only, and `meta`
 * is stripped of secret-looking keys.
 *
 * Resolve it from the container (`SecurityEventRecorder $security` in a controller method).
 */
final class SecurityEventRecorder
{
    public function __construct(private readonly Request $request) {}

    /**
     * @param  string|null  $email  The address typed by the client (for failed logins of unknown accounts).
     * @param  array<string, mixed>  $meta
     */
    public function record(SecurityEventType $type, ?User $user = null, ?string $email = null, array $meta = []): SecurityEvent
    {
        return SecurityEvent::create([
            'user_id' => $user?->getKey(),
            'email' => $email === null ? null : mb_substr(mb_strtolower(trim($email)), 0, 255),
            'type' => $type,
            'ip' => $this->request->ip(),
            'user_agent' => $this->userAgent(),
            'meta' => $meta === [] ? null : MetaSanitizer::clean($meta),
        ]);
    }

    private function userAgent(): ?string
    {
        $userAgent = $this->request->userAgent();

        return $userAgent === null ? null : mb_substr($userAgent, 0, 255);
    }
}
