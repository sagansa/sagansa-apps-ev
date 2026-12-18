<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AccountDeletionService
{
    public function delete(User $user): void
    {
        $suffix = $user->id.'_'.now()->timestamp;

        $user->deleteProfilePhoto();
        $user->tokens()->delete();
        $user->userSubscriptions()->delete();

        $user->forceFill([
            'name' => 'Pengguna Terhapus',
            'email' => "deleted+{$suffix}@invalid.local",
            'password' => Hash::make(Str::random(64)),
            'google_id' => null,
            'apple_id' => null,
            'avatar' => null,
            'email_verified_at' => null,
        ])->save();

        $user->delete();
    }
}
