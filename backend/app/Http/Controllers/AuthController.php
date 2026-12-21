<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Services\PublicLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Register an account and start its session. */
    public function register(Request $request): JsonResponse
    {
        $this->normalizeEmail($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'email' => ['required', 'email', 'max:254', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:72', 'confirmed', function ($attribute, $value, $fail) {
                if (is_string($value) && strlen($value) > 72) {
                    $fail(__('auth.password_length'));
                }
                if (is_string($value) && str_contains($value, "\0")) {
                    $fail(__('limits.password'));
                }
            }],
            'password_confirmation' => ['required', 'string'],
        ]);

        $user = PublicLimits::register($data, $request->ip());
        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return response()->json(['user' => new UserResource($user)], 201);
    }

    /** Log in with email and password. */
    public function login(Request $request): JsonResponse
    {
        $this->normalizeEmail($request);
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string'],
        ]);

        if (strlen($credentials['password']) > 72 || str_contains($credentials['password'], "\0")
            || ! Auth::guard('web')->attempt($credentials + ['is_blocked' => false])) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }
        $request->session()->regenerate();

        return response()->json(['user' => new UserResource(Auth::guard('web')->user())]);
    }

    /** Get the signed-in account. */
    public function user(Request $request): JsonResponse
    {
        return response()->json(['user' => new UserResource($request->user())]);
    }

    /** End the session and rotate its CSRF token. */
    public function logout(Request $request): \Illuminate\Http\Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    private function normalizeEmail(Request $request): void
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => mb_strtolower(trim($request->input('email')))]);
        }
    }
}
