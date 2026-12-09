<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class EmailVerificationController extends Controller
{
    /**
     * Tautan bertanda tangan dari email verifikasi. Tidak memerlukan sesi login
     * agar tetap berfungsi saat dibuka di perangkat atau browser lain.
     */
    public function verify(Request $request, int $id, string $hash): RedirectResponse
    {
        $user = User::find($id);
        if (! $user || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return redirect($this->frontendUrl('/settings?email_verified=invalid'));
        }

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return redirect($this->frontendUrl('/settings?email_verified=1'));
    }

    public function resend(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Email sudah terverifikasi.', 'data' => ['verified' => true]]);
        }

        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $error) {
            Log::warning('Email verification could not be sent.', ['user_id' => $user->id, 'error' => $error->getMessage()]);

            return response()->json(['message' => 'Email verifikasi belum dapat dikirim. Coba lagi beberapa saat lagi.'], 503);
        }

        return response()->json(['message' => 'Tautan verifikasi dikirim ke '.$user->email.'.', 'data' => ['verified' => false]]);
    }

    private function frontendUrl(string $path): string
    {
        return rtrim((string) config('app.frontend_url', config('app.url')), '/').$path;
    }
}
