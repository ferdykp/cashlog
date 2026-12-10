<?php

namespace App\Services\AI;

use App\Support\LocalClock;
use Illuminate\Support\Facades\Cache;

/**
 * Batas harian panggilan Gemini per pengguna, supaya biaya tetap kecil dan satu
 * akun tidak bisa menghabiskan kuota untuk semua orang. Hitungan direset tiap
 * tengah malam waktu lokal.
 */
class AiQuota
{
    public function limit(): int
    {
        return max(0, (int) config('services.devflow_ai.daily_limit_per_user', 60));
    }

    /** Ambil satu jatah. Mengembalikan false bila jatah hari ini sudah habis. */
    public function consume(?int $userId): bool
    {
        if ($userId === null) {
            return true;
        }
        $limit = $this->limit();
        if ($limit === 0) {
            return false;
        }
        $key = $this->key($userId);
        Cache::add($key, 0, now()->addDay());
        $used = (int) Cache::increment($key);
        if ($used > $limit) {
            Cache::decrement($key);

            return false;
        }

        return true;
    }

    public function used(int $userId): int
    {
        return (int) Cache::get($this->key($userId), 0);
    }

    public function remaining(int $userId): int
    {
        return max(0, $this->limit() - $this->used($userId));
    }

    private function key(int $userId): string
    {
        return 'ai-quota:'.$userId.':'.LocalClock::today();
    }
}
