<?php

namespace App\Services\WhatsApp;

use App\Models\User;
use App\Support\DecimalMath;
use Illuminate\Support\Str;

class WhatsAppCommandService
{
    public function respond(User $user, string $input): ?string
    {
        $command = Str::lower(trim(preg_replace('/\s+/u', ' ', $input)));
        $command = $this->correctSimpleCommandTypo($command);
        if (in_array($command, ['bantuan', 'help', 'panduan', 'halo ledger', 'menu', 'commands'], true)) {
            return $this->help();
        }
        $categoryType = match ($command) {
            'kategori pengeluaran' => 'expense',
            'kategori pemasukan' => 'income',
            default => null,
        };
        if ($command === 'kategori' || $categoryType !== null) {
            $query = $user->categories()
                ->whereIn('type', $categoryType ? [$categoryType] : ['expense', 'income'])
                ->orderBy('type')
                ->orderBy('name');
            $categories = $query->get(['name', 'type']);
            $kindLabel = $categoryType === 'expense' ? 'pengeluaran' : 'pemasukan';

            if ($categories->isEmpty()) {
                $description = $categoryType ? 'Kamu belum punya kategori '.$kindLabel.'.' : 'Kamu belum punya kategori sama sekali.';

                return WhatsAppMessageFormat::message('Kategori '.($categoryType ? $kindLabel : 'kamu'), $description, 'Bikin dulu di menu *Kategori* di aplikasi Ledger, terus tambahin *kategori: Nama Kategori* waktu nyatat.');
            }

            $expense = $categories->where('type', 'expense')
                ->map(fn ($category) => '• '.WhatsAppMessageFormat::text($category->name))
                ->implode("\n");
            $income = $categories->where('type', 'income')
                ->map(fn ($category) => '• '.WhatsAppMessageFormat::text($category->name))
                ->implode("\n");

            $sections = [];
            if ($categoryType === null || $categoryType === 'expense') {
                $sections[] = '*Pengeluaran*'.($expense !== '' ? "\n".$expense : "\nBelum ada kategori.");
            }
            if ($categoryType === null || $categoryType === 'income') {
                $sections[] = '*Pemasukan*'.($income !== '' ? "\n".$income : "\nBelum ada kategori.");
            }
            if ($categoryType === null) {
                $sections[] = 'Transfer antar-dompet nggak perlu kategori.';
            }
            $sections[] = 'Tulis namanya persis kayak di daftar, dan taruh di paling akhir. Contoh: *makan 35rb gopay catatan: makan siang kategori: [nama kategori]*.';

            return WhatsAppMessageFormat::message('Kategori '.($categoryType ? $kindLabel : 'kamu'), ...$sections);
        }
        $accounts = fn () => $user->accounts()->where('is_archived', false)->orderBy('name');
        if ($command === 'dompet') {
            $query = $accounts();
            $count = (clone $query)->count();
            if (! $count) {
                return WhatsAppMessageFormat::message('Dompet kamu', 'Kamu belum punya dompet aktif.', 'Tambahin dulu lewat menu *Dompet* di aplikasi Ledger ya.');
            }
            $total = (clone $query)->sum('balance');
            $lines = $query->limit(20)->get()->map(fn ($account) => '💳 *'.WhatsAppMessageFormat::text($account->name)."*\n".WhatsAppMessageFormat::money($account->balance))->implode("\n\n");

            return WhatsAppMessageFormat::message('Dompet kamu', $lines,
                '*Total saldo: '.WhatsAppMessageFormat::money($total).'*',
                $count > 20 ? 'Ini baru 20 dari '.$count.' dompet. Daftar lengkapnya ada di aplikasi Ledger.' : '',
                'Mau cek satu dompet aja? Ketik *saldo [nama dompet]*.');
        }
        if (preg_match('/^saldo(?:\s+(.+))?$/u', $command, $matches)) {
            $name = trim($matches[1] ?? '');
            if ($name === '') {
                return WhatsAppMessageFormat::message('Cek saldo', 'Dompet yang mana nih?', "Contoh: *saldo bca*\nLupa namanya? Ketik *dompet*.");
            }
            $account = $accounts()->get(['name', 'balance'])->first(fn ($item) => Str::lower(trim(preg_replace('/\s+/u', ' ', $item->name))) === $name);
            if (! $account) {
                return WhatsAppMessageFormat::message('Dompetnya nggak ketemu', 'Aku nggak nemu dompet bernama “'.WhatsAppMessageFormat::text($name).'”.', 'Ketik *dompet* buat lihat namanya, terus coba lagi ya.');
            }

            return WhatsAppMessageFormat::message('Saldo '.WhatsAppMessageFormat::text($account->name), '💳 *'.WhatsAppMessageFormat::money($account->balance).'*', 'Sesuai transaksi yang udah kamu catat di Ledger.');
        }
        if (preg_match('/^ringkasan\s+(hari ini|bulan ini)$/u', $command, $matches)) {
            $today = WhatsAppMessageFormat::today();
            $daily = $matches[1] === 'hari ini';
            $start = $daily ? $today : $today->startOfMonth();
            $end = $daily ? $today : $today->endOfMonth();
            $totals = $user->transactions()->whereNull('financial_purpose')->whereIn('type', ['income', 'expense'])
                ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
                ->selectRaw('type, SUM(amount) as total, COUNT(*) as count')->groupBy('type')->get()->keyBy('type');
            $income = DecimalMath::add((string) ($totals->get('income')?->total ?? '0'), '0.00');
            $expense = DecimalMath::add((string) ($totals->get('expense')?->total ?? '0'), '0.00');
            $count = $totals->sum('count');

            return WhatsAppMessageFormat::message('Ringkasan '.$matches[1],
                $daily ? WhatsAppMessageFormat::date($today->toDateString()) : $today->locale('id')->translatedFormat('F Y'),
                '📈 Pemasukan: *'.WhatsAppMessageFormat::money($income)."*\n📉 Pengeluaran: *".WhatsAppMessageFormat::money($expense)."*\n➖ Selisih: *".WhatsAppMessageFormat::money(DecimalMath::subtract($income, $expense)).'*',
                $count ? 'Ada '.$count.' transaksi yang kecatat.' : 'Belum ada transaksi di periode ini.',
                '_Transfer antar-dompet nggak dihitung. Selisih ini beda sama saldo dompet ya._');
        }
        if (in_array($command, ['riwayat', 'riwayat transaksi', 'transaksi terakhir', '5 transaksi terakhir'], true)) {
            $transactions = $user->transactions()->with(['account:id,name', 'relatedAccount:id,name'])->orderByDesc('date')->orderByDesc('id')->limit(5)->get();
            if ($transactions->isEmpty()) {
                return WhatsAppMessageFormat::message('Transaksi terakhir', 'Belum ada transaksi yang kecatat.', 'Ketik *bantuan* buat mulai nyatat.');
            }
            $lines = $transactions->map(function ($tx, $index) {
                $type = match ($tx->type) {
                    'income' => 'Pemasukan', 'transfer' => 'Transfer', default => 'Pengeluaran'
                };
                $wallet = WhatsAppMessageFormat::text($tx->account?->name ?? 'Dompet tidak tersedia');
                if ($tx->type === 'transfer') {
                    $wallet .= ' → '.WhatsAppMessageFormat::text($tx->relatedAccount?->name ?? 'Dompet tidak tersedia');
                }

                return ($index + 1).'. *'.$type.' · '.WhatsAppMessageFormat::money($tx->amount)."*\n📅 ".WhatsAppMessageFormat::date($tx->date->toDateString()).' · '.$wallet
                    .($tx->note ? "\n".WhatsAppMessageFormat::text($tx->note, 100) : '');
            })->implode("\n\n");

            return WhatsAppMessageFormat::message('Transaksi terakhir', $lines, 'Mau lihat atau ubah detailnya? Buka menu *Aktivitas* di aplikasi Ledger.');
        }

        return null;
    }

    private function correctSimpleCommandTypo(string $command): string
    {
        if (str_contains($command, ' ')) {
            return $command;
        }

        $targets = ['bantuan', 'dompet', 'kategori', 'riwayat'];
        $matches = array_values(array_filter(
            $targets,
            fn ($target) => levenshtein($command, $target) === 1
        ));

        return count($matches) === 1 ? $matches[0] : $command;
    }

    public function help(): string
    {
        return WhatsAppMessageFormat::message('Panduan WhatsApp', 'Semua bisa langsung dari chat: catat transaksi, cek saldo, sampai lihat ringkasan.',
            "*🧾 Catat transaksi*\n• Pengeluaran: makan 35rb gopay\n• Pemasukan: gaji 5jt masuk bca\n• Transfer: transfer 100rb bca ke gopay\n• Pakai kategori: makan 35rb gopay kategori: [nama kategori]\n• Lengkap: makan 35rb gopay catatan: makan siang kategori: [nama kategori] tanggal: kemarin",
            "*📊 Cek keuangan*\n• dompet\n• saldo bca\n• kategori / kategori pengeluaran / kategori pemasukan\n• ringkasan hari ini\n• ringkasan bulan ini\n• riwayat",
            "*✅ Dicek dulu sebelum disimpan*\nTiap transaksi aku tunjukin dulu. Balas *1* buat simpan atau *2* buat batal, aku tunggu 30 menit. Ada yang salah? Batalin aja, terus kirim ulang.\nTypo dikit di pemasukan atau pengeluaran biasanya masih aku pahami. Kalau transfer, tulis nama dompetnya persis ya.",
            "*💡 Tips*\n• [nama kategori] = nama persis dari perintah *kategori*\n• Tanggal: *tanggal: hari ini*, *tanggal: kemarin*, *tanggal: 24-11-2026*, atau *tanggal: 2026-11-24*. Kalau nggak ditulis, aku pakai hari ini.\n• Nominal: *50rb*, *50k*, *50000*, atau *1,5jt*");
    }
}
