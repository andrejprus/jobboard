<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

final class UserAdminAction extends FormRequest
{
    public function rules(): array
    {
        return [
            'action' => 'required|in:block,unblock,role,revoke_sessions,notify',
            'reason' => 'required_if:action,block|nullable|string|max:500',
            'role' => 'required_if:action,role|nullable|string|in:candidate,employer,admin',
            'admin_level' => 'required_if:role,admin|nullable|string|in:owner,moderator,technical,analyst',
            'title' => 'required_if:action,notify|nullable|string|max:120',
            'message' => 'required_if:action,notify|nullable|string|max:4000',
        ];
    }
}
