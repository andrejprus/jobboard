<?php

namespace App\Models\CompanyTeams;

use App\Enums\CompanyTeams\CompanyInvitationStatus;
use App\Enums\CompanyTeams\TeamMemberRole;
use Illuminate\Database\Eloquent\Model;

/**
 * @property TeamMemberRole $role
 * @property array<string,mixed> $member_data
 * @property \Illuminate\Support\Carbon $expires_at
 * @property \Illuminate\Support\Carbon|null $revoked_at
 * @property \Illuminate\Support\Carbon|null $accepted_at
 */
final class CompanyInvitation extends Model
{
    protected $fillable = [
        'company_id', 'user_id', 'invited_by', 'email', 'role', 'token_hash', 'member_data', 'expires_at', 'accepted_at', 'revoked_at',
    ];

    protected $hidden = ['token_hash', 'member_data'];

    protected function casts(): array
    {
        return [
            'role' => TeamMemberRole::class,
            'member_data' => 'array',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function status(): CompanyInvitationStatus
    {
        return match (true) {
            $this->accepted_at !== null => CompanyInvitationStatus::Accepted,
            $this->revoked_at !== null => CompanyInvitationStatus::Revoked,
            $this->expires_at->lessThanOrEqualTo(now()) => CompanyInvitationStatus::Expired,
            default => CompanyInvitationStatus::Pending,
        };
    }
}
