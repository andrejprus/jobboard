<?php

namespace App\Services\Audit;

use App\Support\Audit\MetaSanitizer;

use App\Models\Audit\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Writes the audit trail: who did what to which record, from which address. Every administrator write
 * action must call record(); uses of the sensitive abilities (`admin.pii`, `admin.messages.review`) must
 * call recordSensitive() with the justification the admin gave.
 *
 * Resolve it from the container (`AuditLogger $audit` in a controller method, or `app(AuditLogger::class)`):
 * the actor, IP address and user agent come from the current request.
 */
final class AuditLogger
{
    public const MIN_JUSTIFICATION_LENGTH = 10;

    public const MAX_JUSTIFICATION_LENGTH = 500;

    /** @deprecated Use the length constants when building validation rules. */
    public const JUSTIFICATION_RULE = 'required|string|min:'.self::MIN_JUSTIFICATION_LENGTH.'|max:'.self::MAX_JUSTIFICATION_LENGTH;

    public function __construct(private readonly Request $request) {}

    /**
     * @param  string  $action  Dotted name, `<area>.<verb>`: `user.blocked`, `job.hidden`, `report.resolved`.
     * @param  array<string, mixed>  $meta  Free-form details (before/after values, reasons); secrets are stripped.
     */
    public function record(string $action, ?Model $subject = null, array $meta = []): AuditLog
    {
        return AuditLog::create([
            'actor_id' => $this->request->user()?->getKey(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'meta' => $meta === [] ? null : MetaSanitizer::clean($meta),
            'ip' => $this->request->ip(),
            'user_agent' => $this->userAgent(),
        ]);
    }

    /**
     * Record the use of a sensitive ability; the justification is stored with the entry.
     *
     * @param  array<string, mixed>  $meta
     */
    public function recordSensitive(string $action, ?Model $subject, string $justification, array $meta = []): AuditLog
    {
        $justification = trim($justification);

        if (mb_strlen($justification) < self::MIN_JUSTIFICATION_LENGTH) {
            throw new InvalidArgumentException('A sensitive action needs a justification of at least 10 characters.');
        }

        return $this->record($action, $subject, [...$meta, 'justification' => $justification, 'sensitive' => true]);
    }

    private function userAgent(): ?string
    {
        $userAgent = $this->request->userAgent();

        return $userAgent === null ? null : mb_substr($userAgent, 0, 255);
    }
}
