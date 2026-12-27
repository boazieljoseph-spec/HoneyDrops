<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Services\Auth\JwtService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function __construct(private JwtService $jwt)
    {
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = AdminUser::where('email', strtolower(trim($data['email'])))->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json([
                'message' => 'The email or password is not correct.',
                'errors' => ['email' => ['The email or password is not correct.']],
            ], 401);
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $issued = $this->jwt->issue($user);

        return response()->json([
            'token' => $issued['token'],
            'token_type' => 'Bearer',
            'expires_in' => $issued['expires_in'],
            'user' => $this->present($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->present($request->attributes->get('admin_user'))]);
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->attributes->get('admin_user');
        $user->increment('token_version');

        return response()->json(['message' => 'You are signed out.']);
    }

    private function present(AdminUser $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'last_login_at' => $user->last_login_at?->toIso8601String(),
        ];
    }
}
