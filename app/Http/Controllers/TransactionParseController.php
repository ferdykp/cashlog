<?php

namespace App\Http\Controllers;

use App\Services\AI\GeminiParser;
use App\Services\QuickAdd\QuickAddParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Reads a chat-style sentence ("kopi 28rb pakai gopay") into a transaction draft
 * for the quick input. Nothing is saved: the app shows the draft and the person
 * confirms it through the normal transaction endpoint.
 */
class TransactionParseController extends Controller
{
    public function __invoke(Request $request, QuickAddParser $parser, GeminiParser $ai): JsonResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'max:300']]);
        $user = $request->user();
        $text = trim($data['text']);
        $draft = $parser->parse($user, $text);

        // Same rule as the WhatsApp bot: the AI only fills what the local parser missed,
        // never picks a transfer direction, and only returns the person's own names.
        $needsAi = $draft['type'] !== 'transfer' && (
            empty($draft['amount'])
            || empty($draft['account_id'])
            || (empty($draft['category_id']) && $user->categories()->where('type', $draft['type'])->exists())
        );
        if ($needsAi && ($suggestion = $ai->parse($user, $text))) {
            $draft['amount'] = $draft['amount'] ?: ($suggestion['amount'] ?? null);
            if (empty($draft['account_id']) && ! empty($suggestion['account_name']) && ! ($draft['ambiguous_account'] ?? false)) {
                $account = $user->accounts()->where('is_archived', false)
                    ->whereRaw('LOWER(name) = ?', [Str::lower($suggestion['account_name'])])->first();
                $draft['account_id'] = $account?->id;
                $draft['account_name'] = $account?->name;
            }
            if (empty($draft['category_id']) && ! empty($suggestion['category_name'])) {
                $category = $user->categories()->where('type', $draft['type'])
                    ->whereRaw('LOWER(name) = ?', [Str::lower($suggestion['category_name'])])->first();
                $draft['category_id'] = $category?->id;
                $draft['category_name'] = $category?->name;
            }
            if (($draft['note'] ?? '') === '' && ! empty($suggestion['note'])) {
                $draft['note'] = Str::limit($suggestion['note'], 500, '');
            }
            $draft['source'] = 'rule+ai';
        }

        return response()->json(['data' => [
            'type' => $draft['type'],
            'amount' => $draft['amount'],
            'account_id' => $draft['account_id'],
            'account_name' => $draft['account_name'],
            'to_account_id' => $draft['related_account_id'],
            'to_account_name' => $draft['related_account_name'],
            'category_id' => $draft['category_id'],
            'category_name' => $draft['category_name'],
            'note' => ($draft['note'] ?? '') !== '' ? $draft['note'] : $this->describe($text),
            'date' => $draft['date_error'] ? null : $draft['date'],
            'ambiguous_account' => (bool) ($draft['ambiguous_account'] ?? false),
            'source' => $draft['source'],
        ]]);
    }

    /** "kopi susu 28rb pakai gopay" → "Kopi susu": the words before the amount make a readable note. */
    private function describe(string $text): string
    {
        $words = preg_split('/\s+(?:rp\s*)?\d[\d.,]*\s*(?:rb|ribu|k|jt|juta)?\b/iu', $text, 2)[0] ?? '';
        $words = trim(preg_replace('/\b(?:kategori|catatan|tanggal)\s*:.*/iu', '', $words) ?? '');

        return $words === '' || preg_match('/^\d/u', $words) ? '' : Str::ucfirst(Str::limit($words, 120, ''));
    }
}
