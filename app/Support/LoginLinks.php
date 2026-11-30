<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Tautan masuk sekali pakai (hash disimpan di login_tokens). Dipakai magic link email, WA, dan kartu masuk. */
final class LoginLinks
{
    public static function create(User $user, \DateTimeInterface $expires): string
    {
        [$token, $hash] = PublicToken::make(48);
        DB::table('login_tokens')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'token_hash' => $hash,
            'expires_at' => $expires,
            'created_at' => now(),
        ]);

        return route('magic.consume', $token);
    }
}
