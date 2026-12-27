<?php

namespace App\Http\Middleware;

use App\Exceptions\InvalidTokenException;
use App\Models\AdminUser;
use App\Services\Auth\JwtService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class JwtAuth
{
    public function __construct(private JwtService $jwt)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $header = (string) $request->header('Authorization', '');

        if (! preg_match('/^Bearer\s+(.+)$/i', $header, $matches)) {
            return response()->json(['message' => 'Sign in to continue.'], 401);
        }

        try {
            $payload = $this->jwt->decode(trim($matches[1]));
        } catch (InvalidTokenException $e) {
            return response()->json(['message' => $e->getMessage()], 401);
        }

        $user = AdminUser::find($payload->sub ?? null);

        if (! $user || (int) $user->token_version !== (int) ($payload->tv ?? -1)) {
            return response()->json(['message' => 'Your session was closed. Please sign in again.'], 401);
        }

        $request->attributes->set('admin_user', $user);

        return $next($request);
    }
}
