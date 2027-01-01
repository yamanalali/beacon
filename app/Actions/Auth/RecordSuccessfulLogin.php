<?php

namespace App\Actions\Auth;

use App\Models\User;

class RecordSuccessfulLogin
{
    public function __invoke(User $user): void
    {
        $user->forceFill(['last_login_at' => now()])->save();
    }
}
