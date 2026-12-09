<?php

namespace App\Http\Requests\Account;

use App\Support\DecimalMath;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Memastikan akun yang diedit adalah milik user yang sedang login
        return $this->account && $this->account->user_id === $this->user()->id;
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'type' => ['sometimes', 'required', Rule::in(['cash', 'bank', 'ewallet', 'credit_card'])],
            'provider' => ['sometimes', 'nullable', Rule::in(['bca', 'blu', 'mandiri', 'seabank', 'other'])],
            'purpose' => ['sometimes', 'required', Rule::in(['operational', 'savings'])],
            // Saldo tidak boleh diubah langsung. Nilai yang sama dengan saldo saat ini
            // tetap diterima (klien lama mengirim seluruh objek akun) lalu diabaikan.
            'balance' => ['sometimes', 'nullable', function (string $attribute, mixed $value, \Closure $fail) {
                if (! is_numeric($value) || DecimalMath::compare((string) $value, (string) $this->account->balance) !== 0) {
                    $fail('Saldo tidak dapat diubah langsung. Gunakan "Sesuaikan saldo" agar perubahan tercatat sebagai transaksi.');
                }
            }],
            'credit_limit' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:9999999999999.99'],
            'color' => ['nullable', 'string', 'regex:/^#([a-fA-F0-9]{6})$/'],
            'icon' => ['nullable', 'string', 'max:255'],
            'is_archived' => ['nullable', 'boolean'],
        ];
    }

    public function validated($key = null, $default = null): mixed
    {
        $data = parent::validated($key, $default);

        if ($key === null && is_array($data)) {
            unset($data['balance']);
        }

        return $data;
    }
}
