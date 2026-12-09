<?php

namespace App\Services;

use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthServices
{
    public function __construct(private DefaultCategories $defaultCategories) {}

    public function register(array $data): array
    {
        $user = $this->createUser($data);

        $token = $user->createToken('auth-token')->plainTextToken;

        return [
            'user' => new UserResource($user),
            'token' => $token,
        ];
    }

    /** Membuat user baru beserta kategori bawaan dan mengirim email verifikasi. */
    public function createUser(array $data): User
    {
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);
        $this->defaultCategories->seed($user);

        // Kegagalan SMTP tidak boleh menggagalkan pendaftaran; pengguna bisa kirim ulang dari Pengaturan.
        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $error) {
            Log::warning('Email verification could not be sent after registration.', ['user_id' => $user->id, 'error' => $error->getMessage()]);
        }

        return $user;
    }

    public function login(array $data): array
    {
        $user = User::whereRaw('LOWER(email) = ?', [mb_strtolower(trim($data['email']))])->first();

        if (! $user || ! is_string($user->password) || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Email atau password salah'],
            ]);
        }

        $token = $user->createToken('auth-token')->plainTextToken;

        return [
            'user' => new UserResource($user),
            'token' => $token,

        ];
    }

    public function logout(User $user): void
    {
        $token = $user->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }
}
