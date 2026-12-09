<?php

namespace App\Http\Resources;

use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'account_id' => $this->account_id,
            'related_account_id' => $this->related_account_id,
            'category_id' => $this->category_id,
            'amount' => (string) $this->amount,
            'goal_obligation_id' => $this->goal_obligation_id,
            'date' => $this->date?->format('Y-m-d'),
            'note' => $this->note,
            'financial_purpose' => $this->financial_purpose,
            'is_balance_adjustment' => $this->financial_purpose === Transaction::PURPOSE_BALANCE_ADJUSTMENT,
            // Rows created by investments or shared workspaces are read-only in Aktivitas.
            'is_locked' => $this->financial_purpose !== null && $this->financial_purpose !== Transaction::PURPOSE_BALANCE_ADJUSTMENT,
            'purpose_label' => Transaction::purposeLabel($this->financial_purpose),
            'account' => new AccountResource($this->whenLoaded('account')),
            'related_account' => new AccountResource($this->whenLoaded('relatedAccount')),
            'category' => $this->category ? [
                'id' => $this->category->id,
                'name' => $this->category->name,
                'color' => $this->category->color,
                'icon' => $this->category->icon,
            ] : null,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
