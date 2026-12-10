<?php

namespace App\Services\Market;

use App\Models\Asset;
use App\Models\MarketPrice;
use App\Support\DecimalMath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Harga emas harian untuk halaman Aset.
 *
 * - Emas fisik memakai harga buyback Logam Mulia (harga kalau dijual hari ini).
 * - Emas digital memakai estimasi harga emas dunia × kurs USD/IDR.
 * Tidak ada API resmi gratis untuk keduanya, jadi pengambilan bisa gagal kapan saja;
 * kegagalan cukup dicatat di log, harga terakhir tetap dipakai, dan pengguna selalu
 * bisa mengisi harga sendiri.
 */
class GoldPriceService
{
    public const TROY_OUNCE_GRAMS = '31.1034768';

    private const MIN_PER_GRAM = 300000;

    private const MAX_PER_GRAM = 20000000;

    /** @return array{buyback: ?MarketPrice, spot: ?MarketPrice} */
    public function fetch(): array
    {
        return ['buyback' => $this->fetchBuyback(), 'spot' => $this->fetchSpot()];
    }

    public function fetchBuyback(): ?MarketPrice
    {
        $url = config('services.gold_price.buyback_url');
        if (! $url) {
            return null;
        }
        try {
            $response = Http::timeout(config('services.gold_price.timeout', 15))
                ->withHeaders(['User-Agent' => 'Mozilla/5.0 (compatible; LedgerPriceBot/1.0)', 'Accept-Language' => 'id-ID,id;q=0.9'])
                ->get($url);
            $price = $response->successful() ? $this->parseBuyback($response->body()) : null;
        } catch (\Throwable $e) {
            Log::warning('Harga buyback emas gagal diambil', ['error' => $e->getMessage()]);

            return null;
        }
        if (! $price) {
            Log::warning('Harga buyback emas tidak ditemukan di halaman sumber', ['url' => $url]);

            return null;
        }

        return MarketPrice::create(['key' => MarketPrice::GOLD_BUYBACK, 'price' => $price, 'unit' => 'IDR/gram', 'source' => 'Logam Mulia (buyback)', 'captured_at' => now()]);
    }

    public function fetchSpot(): ?MarketPrice
    {
        $spotUrl = config('services.gold_price.spot_url');
        $fxUrl = config('services.gold_price.fx_url');
        if (! $spotUrl || ! $fxUrl) {
            return null;
        }
        try {
            $timeout = config('services.gold_price.timeout', 15);
            $usdPerOunce = $this->firstNumber(Http::timeout($timeout)->acceptJson()->get($spotUrl)->json(), ['price', 'rate', 'value']);
            $fx = Http::timeout($timeout)->acceptJson()->get($fxUrl)->json();
            $idrPerUsd = $this->firstNumber($fx['rates'] ?? $fx['conversion_rates'] ?? $fx, ['IDR', 'idr']);
        } catch (\Throwable $e) {
            Log::warning('Harga emas dunia gagal diambil', ['error' => $e->getMessage()]);

            return null;
        }
        if (! $usdPerOunce || ! $idrPerUsd) {
            return null;
        }
        $perGram = DecimalMath::divide(DecimalMath::multiply($usdPerOunce, $idrPerUsd, 8), self::TROY_OUNCE_GRAMS, 2);
        if (! $this->plausible($perGram)) {
            return null;
        }

        return MarketPrice::create(['key' => MarketPrice::GOLD_SPOT, 'price' => $perGram, 'unit' => 'IDR/gram', 'source' => 'Estimasi emas dunia', 'captured_at' => now()]);
    }

    /** Ambil angka rupiah per gram yang paling dekat dengan kata "buyback". */
    public function parseBuyback(string $html): ?string
    {
        $text = html_entity_decode(strip_tags(preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text);
        if (! preg_match_all('/buy\s*back/i', $text, $matches, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        foreach ($matches[0] as [, $offset]) {
            $window = substr($text, $offset, 300);
            if (preg_match('/Rp\.?\s*([\d.]{6,12})(?:,\d{1,2})?/i', $window, $m)) {
                $value = str_replace('.', '', $m[1]);
                if ($this->plausible($value)) {
                    return $value.'.00';
                }
            }
        }

        return null;
    }

    /** Pasang harga pasar terbaru ke emas yang masih mengikuti harga otomatis. */
    public function applyToAssets(?Asset $only = null): int
    {
        $prices = ['physical' => MarketPrice::latestFor(MarketPrice::GOLD_BUYBACK), 'digital' => MarketPrice::latestFor(MarketPrice::GOLD_SPOT)];
        $prices['physical'] ??= $prices['digital'];
        $prices['digital'] ??= $prices['physical'];
        $applied = 0;
        $query = Asset::where('type', 'gold')->where('auto_price', true)->with(['prices' => fn ($q) => $q->latest('captured_at')->limit(1)]);
        if ($only) {
            $query->whereKey($only->id);
        }
        foreach ($query->get() as $asset) {
            $market = $prices[$asset->storage_type === 'digital' ? 'digital' : 'physical'];
            if (! $market) {
                continue;
            }
            $latest = $asset->prices->first();
            if ($latest && $latest->captured_at->gte($market->captured_at) && $latest->source === $market->source) {
                continue;
            }
            DB::transaction(fn () => $asset->prices()->create([
                'price' => $market->price, 'unit' => 'IDR/gram', 'source' => $market->source, 'captured_at' => $market->captured_at,
            ]));
            $applied++;
        }

        return $applied;
    }

    /** @return array<string, array{price: string, source: string, captured_at: string}|null> */
    public function latest(): array
    {
        $format = fn (?MarketPrice $p) => $p ? ['price' => (string) $p->price, 'source' => $p->source, 'captured_at' => $p->captured_at->toISOString()] : null;

        return [
            'gold_buyback' => $format(MarketPrice::latestFor(MarketPrice::GOLD_BUYBACK)),
            'gold_spot' => $format(MarketPrice::latestFor(MarketPrice::GOLD_SPOT)),
        ];
    }

    private function plausible(string $perGram): bool
    {
        return is_numeric($perGram) && (float) $perGram >= self::MIN_PER_GRAM && (float) $perGram <= self::MAX_PER_GRAM;
    }

    private function firstNumber(mixed $data, array $keys): ?string
    {
        if (! is_array($data)) {
            return null;
        }
        foreach ($keys as $key) {
            if (isset($data[$key]) && is_numeric($data[$key]) && (float) $data[$key] > 0) {
                return number_format((float) $data[$key], 8, '.', '');
            }
        }

        return null;
    }
}
