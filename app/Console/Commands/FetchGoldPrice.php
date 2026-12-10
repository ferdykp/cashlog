<?php

namespace App\Console\Commands;

use App\Services\Market\GoldPriceService;
use Illuminate\Console\Command;

class FetchGoldPrice extends Command
{
    protected $signature = 'prices:gold';

    protected $description = 'Ambil harga emas hari ini (buyback Logam Mulia + estimasi emas dunia) lalu perbarui aset emas';

    public function handle(GoldPriceService $service): int
    {
        $result = $service->fetch();
        foreach (['buyback' => 'Buyback Logam Mulia', 'spot' => 'Estimasi emas dunia'] as $key => $label) {
            $price = $result[$key];
            $price ? $this->info("{$label}: Rp ".number_format((float) $price->price, 0, ',', '.').'/gram') : $this->warn("{$label}: gagal diambil, harga terakhir tetap dipakai.");
        }
        $this->info('Aset emas diperbarui: '.$service->applyToAssets());

        return self::SUCCESS;
    }
}
