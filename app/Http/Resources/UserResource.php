<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Data profil yang boleh dilihat SPA; tidak menyertakan google_id atau token. */
class UserResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'email_verified_at' => $this->email_verified_at?->toISOString(),
            'avatar_url' => $this->avatar_url,
            'google_linked' => $this->google_linked,
            'currency' => $this->currency ?? 'IDR',
            'theme' => $this->theme,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
