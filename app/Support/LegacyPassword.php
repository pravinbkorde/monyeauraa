<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class LegacyPassword
{
    public static function attempt(string $username, string $password): bool
    {
        $user = User::firstWhere('username', $username);
        if (!$user?->legacy_password) {
            return false;
        }
        $parts = explode('$', $user->legacy_password);
        if (count($parts) !== 3 || $parts[0] !== 'pbkdf2_sha256') {
            return false;
        }
        $salt = base64_decode($parts[1], true);
        if ($salt === false || strlen($salt) !== 16) {
            return false;
        }
        $digest = base64_encode(hash_pbkdf2('sha256', $password, $salt, 600000, 32, true));
        if (!hash_equals($parts[2], $digest)) {
            return false;
        }

        $user->forceFill(['password' => Hash::make($password), 'legacy_password' => null])->save();
        Auth::login($user);
        return true;
    }
}

