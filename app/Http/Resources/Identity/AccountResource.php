<?php

namespace App\Http\Resources\Identity;

use App\Models\Users\User;
use App\Services\Avatars\AvatarUrls;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
final class AccountResource extends JsonResource
{
    public function __construct(User $user, private readonly array $abilities)
    {
        parent::__construct($user);
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'avatar_url' => $this->whenNotNull(AvatarUrls::account($this->resource)),
            'email' => $this->email,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'preferred_locale' => $this->preferred_locale,
            'email_verified' => $this->hasVerifiedEmail(),
            'cabinet' => $this->cabinet(),
            'admin_level' => $this->admin_level?->value,
            'abilities' => $this->abilities,
        ];
    }
}
