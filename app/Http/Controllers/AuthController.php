<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Services\AuthServices;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function __construct(
        private AuthServices $authService
    ) {}
    // laravel akan otomatis memberikan AuthServices (authService)
    // ini disebut dengan Dependency Injection

    public function register(RegisterRequest $request): JsonResponse
    {
        $result = $this->authService->register(
            $request->validated()
        );

        return response()->json([
            'message' => 'Registrasi Berhasil',
            'data' => $result,
        ], 201);
    }

    /** Pendaftaran dari SPA: langsung masuk lewat sesi cookie, tanpa bearer token. */
    public function sessionRegister(RegisterRequest $request): JsonResponse
    {
        $user = $this->authService->createUser($request->validated());

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return response()->json([
            'message' => 'Registrasi Berhasil',
            'data' => ['user' => new UserResource($user->fresh())],
        ], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->authService->login(
            $request->validated()
        );

        return response()->json([
            'message' => 'Login Berhasil',
            'data' => $result,
        ]);
    }

    public function sessionLogin(LoginRequest $request): JsonResponse
    {
        $credentials = $request->validated();

        if (! Auth::guard('web')->attempt($credentials)) {
            return response()->json([
                'message' => 'Email atau password salah',
                'errors' => ['email' => ['Email atau password salah']],
            ], 422);
        }

        $request->session()->regenerate();

        return response()->json([
            'message' => 'Login Berhasil',
            'data' => ['user' => new UserResource($request->user('web'))],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->authService->logout(
            $request->user()
        );

        return response()->json([
            'message' => 'Logout Berhasil',
        ]);
    }

    public function sessionLogout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Logout Berhasil']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'data' => new UserResource($request->user()),
        ]);
    }
}
