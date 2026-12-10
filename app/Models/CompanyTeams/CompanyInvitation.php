<?php

namespace App\Models\CompanyTeams;

use Illuminate\Database\Eloquent\Model;

final class CompanyInvitation extends Model
{
    protected $fillable = [
        'company_id', 'user_id', 'invited_by', 'email', 'role', 'token_hash', 'member_data', 'expires_at', 'accepted_at', 'revoked_at',
    ];

    protected $hidden = ['token_hash', 'member_data'];

    protected function casts(): array
    {
        return [
            'member_data' => 'array',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function status(): string
    {
        return match (true) {
            $this->accepted_at !== null => 'accepted',
            $this->revoked_at !== null => 'revoked',
            $this->expires_at->lessThanOrEqualTo(now()) => 'expired',
            default => 'pending',
        };
    }
}
