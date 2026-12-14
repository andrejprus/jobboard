<?php

namespace App\Actions\Companies;

use App\Exceptions\ApiProblem;
use App\Models\Audit\AuditLog;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class AuthorizeBusinessWrite
{
    public function __construct(private AuditLogger $audit) {}

    /** Call within the write transaction. The administrator lock also serializes retries. */
    public function handle(User $actor, string $ability): void
    {
        $current = User::query()->lockForUpdate()->findOrFail($actor->id);
        abort_if($current->isBlocked(), 403);
        $gate = Gate::forUser($current);
        $gate->authorize('admin.users.roles');
        $gate->authorize($ability);
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $model
     * @param  Closure(): T  $create
     * @return T
     */
    public function create(User $actor, string $ability, string $model, array $input, Closure $create): Model
    {
        return DB::transaction(function () use ($actor, $ability, $model, $input, $create): Model {
            $this->handle($actor, $ability);
            $key = $input['request_uuid'] ?? null;
            $event = $ability.'.created';
            $meta = [];
            if ($key !== null) {
                ksort($input);
                $identity = hash_hmac('sha256', json_encode($input, JSON_THROW_ON_ERROR), config('app.key'));
                $receipt = AuditLog::query()->where('actor_id', $actor->id)->where('action', $event)
                    ->where('meta->request_uuid', $key)->first();
                if ($receipt) {
                    ApiProblem::unless(hash_equals($receipt->getAttribute('meta')['identity'] ?? '', $identity), 409, 'api_errors.conflict');
                    $existing = $model::query()->lockForUpdate()->find($receipt->subject_id);
                    ApiProblem::when($existing === null, 409, 'api_errors.conflict');

                    return $existing;
                }
                // The admin.* audit entry is outside the public company/job histories.
                $meta = ['request_uuid' => $key, 'identity' => $identity];
            }

            $record = $create();
            $this->audit->record($event, $record, $meta);

            return $record;
        }, attempts: 3);
    }
}
