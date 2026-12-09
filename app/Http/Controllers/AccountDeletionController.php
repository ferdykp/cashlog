<?php

namespace App\Http\Controllers;

use App\Services\AccountDeletionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AccountDeletionController extends Controller
{
    public function __invoke(Request $request, AccountDeletionService $deletion): JsonResponse
    {
        $user = $request->user();
        // Akun yang dibuat lewat Google memiliki password acak yang tidak diketahui pemiliknya.
        $passwordRequired = ! filled($user->google_id);
        $data = $request->validate([
            'confirm_email' => ['required', 'string', 'max:255'],
            'password' => [$passwordRequired ? 'required' : 'nullable', 'string'],
        ], [
            'confirm_email.required' => 'Ketik email akun Anda untuk konfirmasi.',
            'password.required' => 'Masukkan password untuk konfirmasi.',
        ]);

        if (mb_strtolower(trim($data['confirm_email'])) !== mb_strtolower(trim((string) $user->email))) {
            throw ValidationException::withMessages(['confirm_email' => 'Email konfirmasi tidak sama dengan email akun.']);
        }
        if (($passwordRequired || filled($data['password'] ?? null)) && ! Hash::check((string) ($data['password'] ?? ''), $user->password)) {
            throw ValidationException::withMessages(['password' => 'Password salah.']);
        }

        $deletion->delete($user);

        Auth::guard('web')->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Akun dan seluruh data Anda telah dihapus.']);
    }
}
