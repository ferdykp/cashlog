<?php

namespace App\Services\WhatsApp;

use App\Models\Debt;
use App\Models\User;
use App\Models\WhatsAppConnection;
use App\Services\Debts\SplitBillService;
use App\Services\QuickAdd\QuickAddParser;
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
        if (preg_match('/^(split|patungan|bagi)\s+/u', $command)) {
            return $this->split($user, trim(preg_replace('/\s+/u', ' ', $input)));
        }
        if (in_array($command, ['rekap', 'rekap mingguan', 'rekap minggu lalu'], true)) {
            return app(ProactiveWhatsAppService::class)->weeklyRecap($user);
        }
        if (preg_match('/^(stop|matikan|nyalakan|aktifkan|start)\s+(rekap|peringatan|pengingat|email|notif|notifikasi)$/u', $command, $toggle)) {
            return $this->toggleNotifications($user, in_array($toggle[1], ['nyalakan', 'aktifkan', 'start'], true), $toggle[2]);
        }
        if (in_array($command, ['piutang', 'utang', 'utangku', 'hutang'], true)) {
            return $this->debts($user, $command === 'piutang' ? Debt::RECEIVABLE : Debt::PAYABLE);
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

    /**
     * "split 180rb sama budi, ani, cici buat bakso" → piutang per orang.
     * "split 180rb ber-4" → cuma hitung bagian per orang.
     */
    private function split(User $user, string $input): string
    {
        if (! preg_match('/^(?:split|patungan|bagi)\s+(.+?)(?:\s+(?:buat|untuk|utk)\s+(.+))?$/iu', $input, $m)) {
            return $this->splitHelp();
        }
        $body = $m[1];
        $title = trim($m[2] ?? '') ?: 'Patungan';
        $amount = null;
        $amountToken = '';
        $rest = $body;
        if (preg_match('/^(\S+(?:\s*(?:rb|ribu|k|jt|juta)\b)?)\s*(.*)$/iu', $body, $parts)) {
            $amountToken = $parts[1];
            $amount = app(QuickAddParser::class)->amountFrom($parts[1]);
            $rest = trim($parts[2]);
        }
        if (! $amount || DecimalMath::compare($amount, '0.00') <= 0) {
            return $this->splitHelp();
        }

        if (preg_match('/^ber-?\s*(\d{1,2})$/iu', $rest, $count)) {
            $people = max(2, (int) $count[1]);
            $shares = SplitBillService::equalShares($amount, $people);

            return WhatsAppMessageFormat::message('Hitung patungan', WhatsAppMessageFormat::money($amount).' dibagi '.$people.' orang = *'.WhatsAppMessageFormat::money($shares[count($shares) - 1]).'* per orang.',
                'Mau sekalian aku catat jadi piutang? Tulis nama temannya: *split '.WhatsAppMessageFormat::text($amountToken, 20).' sama budi, ani, cici buat '.WhatsAppMessageFormat::text(Str::lower($title), 40).'*');
        }

        $names = preg_split('/\s*(?:,|&|\bdan\b|\bsama\b|\bdgn\b|\bdengan\b)\s*/iu', preg_replace('/^(?:sama|dgn|dengan|ke)\s+/iu', '', $rest));
        $names = array_values(array_unique(array_filter(array_map(fn ($name) => Str::title(trim(WhatsAppMessageFormat::text($name, 60))), $names))));
        $names = array_values(array_filter($names, fn ($name) => ! in_array(Str::lower($name), ['aku', 'saya', 'gue', 'gw'], true)));
        if (! $names || count($names) > 20) {
            return $this->splitHelp();
        }

        $shares = SplitBillService::equalShares($amount, count($names) + 1);
        $bill = app(SplitBillService::class)->create($user, [
            'title' => WhatsAppMessageFormat::text($title, 120),
            'total_amount' => $amount,
            'my_share' => $shares[0],
            'method' => 'equal',
            'participants' => array_map(fn ($name, $i) => ['name' => $name, 'amount' => $shares[$i + 1]], $names, array_keys($names)),
        ]);
        $lines = $bill->debts->map(fn ($debt) => '• '.WhatsAppMessageFormat::text($debt->person_name).': *'.WhatsAppMessageFormat::money($debt->amount).'*')->implode("\n");

        return WhatsAppMessageFormat::message('Patungan dicatat ✅', '*'.WhatsAppMessageFormat::text($bill->title).'* · total '.WhatsAppMessageFormat::money($bill->total_amount).', bagianmu '.WhatsAppMessageFormat::money($bill->my_share).'.',
            $lines,
            'Saldo dompet belum aku ubah. Kalau tadi kamu yang bayar, catat pengeluarannya kayak biasa (misal *makan '.WhatsAppMessageFormat::money($bill->total_amount).' gopay*), atau atur dompetnya di menu *Patungan & Utang*.',
            'Teks tagihan siap kirim ada di menu *Patungan & Utang* di aplikasi.');
    }

    private function toggleNotifications(User $user, bool $enable, string $what): string
    {
        $columns = match ($what) {
            'rekap' => ['weekly_recap_enabled'],
            'peringatan' => ['budget_alerts_enabled'],
            'pengingat' => ['due_reminders_enabled'],
            'email' => ['email_imports_enabled'],
            default => ['weekly_recap_enabled', 'budget_alerts_enabled', 'due_reminders_enabled', 'email_imports_enabled'],
        };
        WhatsAppConnection::where('user_id', $user->id)->update(array_fill_keys($columns, $enable));
        $label = match ($what) {
            'rekap' => 'Rekap mingguan',
            'peringatan' => 'Peringatan anggaran',
            'pengingat' => 'Pengingat jatuh tempo',
            'email' => 'Konfirmasi transaksi dari email',
            default => 'Semua pesan otomatis',
        };

        return WhatsAppMessageFormat::message($enable ? 'Siap, dinyalain ✅' : 'Oke, dimatiin', $label.($enable ? ' bakal aku kirim lagi.' : ' gak aku kirim lagi.'),
            $enable ? 'Bisa dimatiin kapan aja dengan *stop '.$what.'*.' : 'Mau nyalain lagi? Ketik *nyalakan '.$what.'* atau atur di halaman WhatsApp di aplikasi.');
    }

    private function splitHelp(): string
    {
        return WhatsAppMessageFormat::message('Cara bagi tagihan', "Tulis nominal dan nama teman yang ikut, contoh:\n• *split 180rb sama budi, ani, cici buat bakso*\n• *split 180rb ber-4* (cuma hitung per orang)",
            'Kamu otomatis dihitung ikut patungan. Bagian teman-teman jadi piutang yang bisa dicek dengan *piutang*.');
    }

    private function debts(User $user, string $direction): string
    {
        $open = $user->debts()->where('status', 'open')->where('direction', $direction)->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END')->orderBy('due_date')->limit(50)->get();
        $receivable = $direction === Debt::RECEIVABLE;
        if ($open->isEmpty()) {
            return WhatsAppMessageFormat::message($receivable ? 'Piutang' : 'Utangmu', $receivable ? 'Gak ada yang utang ke kamu. Aman! 🎉' : 'Kamu gak punya utang. Mantap! 🎉');
        }
        $total = '0.00';
        $people = [];
        foreach ($open as $debt) {
            $total = DecimalMath::add($total, $debt->remaining_amount);
            $key = Str::lower($debt->person_name);
            $people[$key] ??= ['name' => $debt->person_name, 'amount' => '0.00'];
            $people[$key]['amount'] = DecimalMath::add($people[$key]['amount'], $debt->remaining_amount);
        }
        $lines = collect($people)->sortByDesc(fn ($p) => (float) $p['amount'])->take(15)
            ->map(fn ($p) => '• '.WhatsAppMessageFormat::text($p['name']).': *'.WhatsAppMessageFormat::money($p['amount']).'*')->implode("\n");

        return WhatsAppMessageFormat::message($receivable ? 'Piutang' : 'Utangmu', $lines,
            '*Total: '.WhatsAppMessageFormat::money($total).'*',
            'Tandai lunas atau kirim tagihan dari menu *Patungan & Utang* di aplikasi.');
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
            "*🤝 Patungan & utang*\n• split 180rb sama budi, ani buat bakso\n• split 180rb ber-4\n• piutang / utang",
            "*🔔 Rekap & pengingat*\n• rekap (rekap minggu lalu)\n• nyalakan rekap / peringatan / pengingat / email\n• stop rekap / peringatan / pengingat / email / notif\n• Transaksi dari email dikirim ke sini, balas *1* simpan atau *2* abaikan",
            "*✅ Dicek dulu sebelum disimpan*\nTiap transaksi aku tunjukin dulu. Balas *1* buat simpan atau *2* buat batal, aku tunggu 30 menit. Ada yang salah? Batalin aja, terus kirim ulang.\nTypo dikit di pemasukan atau pengeluaran biasanya masih aku pahami. Kalau transfer, tulis nama dompetnya persis ya.",
            "*💡 Tips*\n• [nama kategori] = nama persis dari perintah *kategori*\n• Tanggal: *tanggal: hari ini*, *tanggal: kemarin*, *tanggal: 24-11-2026*, atau *tanggal: 2026-11-24*. Kalau nggak ditulis, aku pakai hari ini.\n• Nominal: *50rb*, *50k*, *50000*, atau *1,5jt*");
    }
}
