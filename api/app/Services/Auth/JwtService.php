<?php

namespace App\Services\Auth;

use App\Exceptions\InvalidTokenException;
use App\Models\AdminUser;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Str;
use Throwable;

class JwtService
{
    /**
     * @return array{token: string, expires_in: int}
     */
    public function issue(AdminUser $user): array
    {
        $now = time();
        $ttlSeconds = max(1, (int) config('honey.jwt.ttl', 60)) * 60;

        $payload = [
            'iss' => (string) config('honey.jwt.issuer'),
            'sub' => (string) $user->id,
            'tv' => (int) $user->token_version,
            'iat' => $now,
            'exp' => $now + $ttlSeconds,
            'jti' => (string) Str::uuid(),
        ];

        $token = JWT::encode($payload, (string) config('honey.jwt.secret'), 'HS256');

        return ['token' => $token, 'expires_in' => $ttlSeconds];
    }

    public function decode(string $token): object
    {
        try {
            $payload = JWT::decode($token, new Key((string) config('honey.jwt.secret'), 'HS256'));
        } catch (Throwable) {
            throw new InvalidTokenException('Your session is not valid or has expired. Please sign in again.');
        }

        if (($payload->iss ?? null) !== (string) config('honey.jwt.issuer')) {
            throw new InvalidTokenException('Your session is not valid or has expired. Please sign in again.');
        }

        return $payload;
    }
}
