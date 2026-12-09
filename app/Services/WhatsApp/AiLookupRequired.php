<?php

namespace App\Services\WhatsApp;

use RuntimeException;

/**
 * Sinyal internal: draf membutuhkan AI. Transaksi database dibatalkan dulu,
 * AI dipanggil tanpa memegang lock, lalu pesan diproses ulang dengan hasilnya.
 */
class AiLookupRequired extends RuntimeException
{
    public function __construct(public readonly int $userId)
    {
        parent::__construct('AI lookup required before the draft can be built.');
    }
}
