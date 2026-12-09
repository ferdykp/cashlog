<?php

namespace App\Http\Requests\Account;

use App\Support\LocalClock;
use Illuminate\Foundation\Http\FormRequest;

class AdjustAccountBalanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->account && $this->account->user_id === $this->user()->id;
    }

    public function rules(): array
    {
        return [
            // Saldo akhir yang diinginkan; selisihnya dicatat sebagai transaksi penyesuaian.
            'target_balance' => ['required', 'numeric', 'decimal:0,2', 'between:-9999999999999.99,9999999999999.99'],
            'date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.LocalClock::today()],
            'note' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:80'],
        ];
    }

    public function messages(): array
    {
        return [
            'target_balance.required' => 'Saldo baru wajib diisi.',
            'target_balance.numeric' => 'Saldo baru harus berupa angka.',
            'target_balance.decimal' => 'Saldo baru maksimal memiliki 2 angka desimal.',
            'target_balance.between' => 'Saldo baru di luar batas yang diizinkan.',
            'date.before_or_equal' => 'Tanggal penyesuaian tidak boleh di masa depan.',
        ];
    }
}
