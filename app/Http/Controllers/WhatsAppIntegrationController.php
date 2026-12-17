<?php

namespace App\Http\Controllers;

use App\Models\ConversationSession;
use App\Models\User;
use App\Models\WhatsAppConnection;
use App\Models\WhatsAppPairingCode;
use App\Models\WhatsAppVerificationCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WhatsAppIntegrationController extends Controller
{
    public function status(Request $r): JsonResponse
    {
        $c = WhatsAppConnection::where('user_id', $r->user()->id)->first();

        return response()->json(['data' => $c ? [
            'connected' => $c->status === 'connected', 'phone_number' => $c->phone_number, 'verified_at' => $c->verified_at,
            'weekly_recap_enabled' => (bool) $c->weekly_recap_enabled,
            'budget_alerts_enabled' => (bool) $c->budget_alerts_enabled,
            'due_reminders_enabled' => (bool) $c->due_reminders_enabled,
            'email_imports_enabled' => (bool) $c->email_imports_enabled,
        ] : ['connected' => false]]);
    }

    public function preferences(Request $r): JsonResponse
    {
        $data = $r->validate([
            'weekly_recap_enabled' => ['sometimes', 'boolean'],
            'budget_alerts_enabled' => ['sometimes', 'boolean'],
            'due_reminders_enabled' => ['sometimes', 'boolean'],
            'email_imports_enabled' => ['sometimes', 'boolean'],
        ]);
        $c = WhatsAppConnection::where('user_id', $r->user()->id)->where('status', 'connected')->first();
        abort_unless($c, 409, 'Sambungkan WhatsApp dulu ya.');
        $c->update($data);

        return $this->status($r);
    }

    public function pairing(Request $r): JsonResponse
    {
        return response()->json(['message' => 'Gunakan verifikasi OTP melalui Pengaturan > WhatsApp.'], 410);
    }

    public function disconnect(Request $r): JsonResponse
    {
        DB::transaction(function () use ($r) {
            User::whereKey($r->user()->id)->lockForUpdate()->firstOrFail();
            WhatsAppConnection::where('user_id', $r->user()->id)->delete();
            ConversationSession::where('user_id', $r->user()->id)->delete();
            WhatsAppPairingCode::where('user_id', $r->user()->id)->whereNull('used_at')->update(['used_at' => now()]);
            WhatsAppVerificationCode::where('user_id', $r->user()->id)->whereNull('used_at')->update(['used_at' => now()]);
        });

        return response()->json(['message' => 'WhatsApp berhasil diputuskan.']);
    }
}
