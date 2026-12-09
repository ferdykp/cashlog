<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ProfileController extends Controller
{
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        if ($user->google_id && isset($data['email']) && mb_strtolower(trim($data['email'])) !== mb_strtolower(trim($user->email))) {
            return response()->json([
                'message' => 'Email tidak dapat diubah selama akun Google terhubung.',
                'errors' => ['email' => ['Putuskan hubungan Google terlebih dahulu sebelum mengubah email.']],
            ], 422);
        }

        $oldAvatar = $user->avatar;
        $newAvatar = null;
        try {
            if ($request->hasFile('avatar')) {
                $newAvatar = $request->file('avatar')->store('avatars', 'public');
                $data['avatar'] = $newAvatar;
            }
            $emailChanged = isset($data['email'])
                && mb_strtolower(trim($data['email'])) !== mb_strtolower(trim((string) $user->email));
            $user->fill($data);
            if ($emailChanged) {
                // Email baru harus dibuktikan lagi sebelum dipakai untuk menerima undangan.
                $user->email_verified_at = null;
            }
            $user->save();
        } catch (\Throwable $error) {
            if ($newAvatar) {
                Storage::disk('public')->delete($newAvatar);
            }
            throw $error;
        }
        if ($newAvatar && $oldAvatar) {
            Storage::disk('public')->delete($oldAvatar);
        }
        if ($emailChanged) {
            try {
                $user->sendEmailVerificationNotification();
            } catch (\Throwable $error) {
                Log::warning('Email verification could not be sent after email change.', ['user_id' => $user->id, 'error' => $error->getMessage()]);
            }
        }

        return response()->json([
            'message' => 'Profil berhasil diperbarui.',
            'data' => new UserResource($user->fresh()),
        ]);
    }
}
