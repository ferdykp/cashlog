<?php

namespace App\Services\WhatsApp;

use App\Jobs\SendProactiveWhatsAppMessage;
use App\Models\Asset;
use App\Models\BillPayment;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Debt;
use App\Models\User;
use App\Models\WhatsAppConnection;
use App\Support\DecimalMath;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Pesan WA yang dikirim tanpa diminta: rekap mingguan, peringatan anggaran,
 * dan pengingat jatuh tempo. Semuanya opt-in, maksimal sekali per periode,
 * dan diberi jeda acak antar penerima supaya nomor bot tidak ditandai spam.
 */
class ProactiveWhatsAppService
{
    private int $delay = 0;

    /** @return iterable<WhatsAppConnection> */
    public function recipients(string $preference): iterable
    {
        return WhatsAppConnection::query()->where('status', 'connected')->where($preference, true)->with('user')->lazyById(100);
    }

    /** Antrekan pesan bila belum pernah dikirim untuk periode ini. */
    public function queue(User $user, string $kind, string $periodKey, string $text): bool
    {
        try {
            $id = DB::table('whatsapp_proactive_messages')->insertGetId([
                'user_id' => $user->id, 'kind' => $kind, 'period_key' => $periodKey,
                'status' => 'queued', 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }
        $min = (int) config('services.whatsapp.proactive_delay_min', 4);
        $max = max($min, (int) config('services.whatsapp.proactive_delay_max', 12));
        $this->delay += random_int($min, $max);
        SendProactiveWhatsAppMessage::dispatch($id, $user->id, $text)->delay(now()->addSeconds($this->delay));

        return true;
    }

    public function weeklyRecap(User $user, ?CarbonImmutable $today = null): string
    {
        $today ??= WhatsAppMessageFormat::today();
        $start = $today->startOfWeek()->subWeek();
        $end = $start->endOfWeek();
        $totals = fn ($from, $to) => $user->transactions()->whereNull('financial_purpose')->whereIn('type', ['income', 'expense'])
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('type, SUM(amount) as total')->groupBy('type')->pluck('total', 'type');
        $now = $totals($start, $end);
        $before = $totals($start->subWeek(), $end->subWeek());
        $expense = DecimalMath::add((string) ($now['expense'] ?? 0), '0.00');
        $income = DecimalMath::add((string) ($now['income'] ?? 0), '0.00');
        $previous = DecimalMath::add((string) ($before['expense'] ?? 0), '0.00');

        $sections = [WhatsAppMessageFormat::date($start->toDateString()).' – '.WhatsAppMessageFormat::date($end->toDateString())];
        $summary = '📉 Keluar: *'.WhatsAppMessageFormat::money($expense)."*\n📈 Masuk: *".WhatsAppMessageFormat::money($income).'*';
        if (DecimalMath::compare($previous, '0.00') > 0) {
            $diff = round(((float) $expense - (float) $previous) / (float) $previous * 100);
            $summary .= "\n".($diff > 0 ? '⬆️ '.$diff.'% lebih boros' : ($diff < 0 ? '⬇️ '.abs($diff).'% lebih hemat' : '➖ Sama aja')).' dari minggu sebelumnya';
        }
        $sections[] = $summary;

        $top = $user->transactions()->whereNull('transactions.financial_purpose')->where('transactions.type', 'expense')
            ->whereBetween('transactions.date', [$start->toDateString(), $end->toDateString()])
            ->leftJoin('categories', 'categories.id', '=', 'transactions.category_id')
            ->selectRaw("COALESCE(categories.name, 'Tanpa kategori') as name, SUM(transactions.amount) as total")
            ->groupBy('categories.name')->orderByDesc('total')->limit(3)->get();
        if ($top->isNotEmpty()) {
            $sections[] = "*Paling banyak buat*\n".$top->map(fn ($row, $i) => ($i + 1).'. '.WhatsAppMessageFormat::text($row->name).' · '.WhatsAppMessageFormat::money(DecimalMath::add((string) $row->total, '0.00')))->implode("\n");
        }

        $budgets = $this->budgetsFor($user, $today);
        $tight = $budgets->filter(fn ($b) => $b['percent'] >= 80)->take(3);
        if ($tight->isNotEmpty()) {
            $sections[] = "*Anggaran yang mepet*\n".$tight->map(fn ($b) => '• '.WhatsAppMessageFormat::text($b['name']).': '.$b['percent'].'% kepakai')->implode("\n");
        }

        $upcoming = $user->bills()->where('status', 'active')->whereDate('due_date', '>=', $today->toDateString())->whereDate('due_date', '<=', $today->addDays(7)->toDateString())->orderBy('due_date')->limit(5)->get();
        if ($upcoming->isNotEmpty()) {
            $sections[] = "*Tagihan 7 hari ke depan*\n".$upcoming->map(fn ($bill) => '• '.WhatsAppMessageFormat::text($bill->name).' · '.WhatsAppMessageFormat::money($bill->amount).' ('.$bill->due_date->locale('id')->translatedFormat('j M').')')->implode("\n");
        }

        $receivable = $user->debts()->where('status', 'open')->where('direction', Debt::RECEIVABLE)->get()
            ->reduce(fn ($carry, $debt) => DecimalMath::add($carry, $debt->remaining_amount), '0.00');
        if (DecimalMath::compare($receivable, '0.00') > 0) {
            $sections[] = '🤝 Masih ada piutang *'.WhatsAppMessageFormat::money($receivable).'*. Ketik *piutang* buat lihat siapa aja.';
        }

        $sections[] = '_Gak mau dapet rekap lagi? Ketik *stop rekap*._';

        return WhatsAppMessageFormat::message('Rekap minggu lalu', ...$sections);
    }

    /** @return array<int, array{key:string, text:string}> */
    public function budgetAlerts(User $user, ?CarbonImmutable $today = null): array
    {
        $today ??= WhatsAppMessageFormat::today();
        $alerts = [];
        foreach ($this->budgetsFor($user, $today) as $budget) {
            $threshold = $budget['percent'] >= 100 ? 100 : ($budget['percent'] >= 80 ? 80 : null);
            if (! $threshold) {
                continue;
            }
            $name = WhatsAppMessageFormat::text($budget['name']);
            $daysLeft = (int) $today->endOfMonth()->format('j') - (int) $today->format('j') + 1;
            $text = $threshold === 100
                ? WhatsAppMessageFormat::message('Anggaran jebol 😬', 'Anggaran *'.$name.'* udah kepakai '.$budget['percent'].'% ('.WhatsAppMessageFormat::money($budget['spent']).' dari '.WhatsAppMessageFormat::money($budget['limit']).').', 'Gak apa-apa, yang penting ketahuan. Coba rem dulu sampai akhir bulan ya.', '_Matikan peringatan: ketik *stop peringatan*._')
                : WhatsAppMessageFormat::message('Anggaran mulai mepet', 'Anggaran *'.$name.'* udah kepakai '.$budget['percent'].'%. Sisa *'.WhatsAppMessageFormat::money(DecimalMath::subtract($budget['limit'], $budget['spent'])).'* buat '.$today->diffInDays($today->endOfMonth()->startOfDay()) + 1 .' hari lagi.', '_Matikan peringatan: ketik *stop peringatan*._');
            $alerts[] = ['key' => 'budget:'.$budget['id'].':'.$today->format('Y-m').':'.$threshold, 'text' => $text];
        }

        return $alerts;
    }

    public function dueReminder(User $user, ?CarbonImmutable $today = null): ?string
    {
        $today ??= WhatsAppMessageFormat::today();
        $tomorrow = $today->addDay()->toDateString();
        $bills = $user->bills()->where('status', 'active')->where('reminder_enabled', true)->where('auto_pay_enabled', false)
            ->whereDate('due_date', '>=', $today->toDateString())->whereDate('due_date', '<=', $tomorrow)->orderBy('due_date')->limit(8)->get();
        $debts = $user->debts()->where('status', 'open')->whereDate('due_date', '>=', $today->toDateString())->whereDate('due_date', '<=', $tomorrow)->limit(8)->get();
        // Tagihan auto-pay: kabari sehari sebelumnya (dan peringatkan bila saldo kurang), lalu hasil potongan hari ini.
        $autoBills = $user->bills()->where('status', 'active')->where('reminder_enabled', true)->where('auto_pay_enabled', true)
            ->whereDate('due_date', $tomorrow)->with('autoPayAccount:id,name,balance')->orderBy('due_date')->limit(8)->get();
        $payments = BillPayment::where('user_id', $user->id)->where('attempted_at', '>=', $today->startOfDay())
            ->whereHas('bill', fn ($q) => $q->where('reminder_enabled', true))
            ->with(['bill:id,name', 'account:id,name'])->orderBy('id')->limit(8)->get();
        if ($bills->isEmpty() && $debts->isEmpty() && $autoBills->isEmpty() && $payments->isEmpty()) {
            return null;
        }
        $when = fn ($date) => $date->format('Y-m-d') === $today->toDateString() ? 'hari ini' : 'besok';
        $sections = ['Biar gak kelewat:'];
        if ($bills->isNotEmpty()) {
            $sections[] = "*Tagihan*\n".$bills->map(fn ($b) => '• '.WhatsAppMessageFormat::text($b->name).' · '.WhatsAppMessageFormat::money($b->amount).' ('.$when($b->due_date).')')->implode("\n");
        }
        if ($payments->isNotEmpty()) {
            $sections[] = "*Pembayaran otomatis hari ini*\n".$payments->map(function ($p) {
                $name = WhatsAppMessageFormat::text($p->bill?->name).' · '.WhatsAppMessageFormat::money($p->amount);

                return match ($p->status) {
                    'paid' => '✅ '.$name.' sudah terpotong dari '.WhatsAppMessageFormat::text($p->account?->name),
                    'insufficient_balance' => '⚠️ '.$name.' belum terpotong: saldo '.WhatsAppMessageFormat::text($p->account?->name).' kurang. Isi saldo, nanti dicoba lagi.',
                    default => '⚠️ '.$name.' belum terpotong: dompet pembayaran nggak tersedia. Pilih dompet aktif di pengaturan tagihan.',
                };
            })->implode("\n");
        }
        if ($autoBills->isNotEmpty()) {
            $sections[] = "*Dipotong otomatis besok*\n".$autoBills->map(function ($b) {
                $account = $b->autoPayAccount;
                $warn = ! $account || DecimalMath::compare((string) $account->balance, (string) $b->amount) < 0 ? ' ⚠️ saldo belum cukup' : '';

                return '• '.WhatsAppMessageFormat::text($b->name).' · '.WhatsAppMessageFormat::money($b->amount).' dari '.WhatsAppMessageFormat::text($account?->name ?? 'dompet belum dipilih').$warn;
            })->implode("\n");
        }
        if ($debts->isNotEmpty()) {
            $sections[] = "*Utang-piutang*\n".$debts->map(fn ($d) => '• '.($d->direction === Debt::RECEIVABLE ? WhatsAppMessageFormat::text($d->person_name).' bayar ke kamu ' : 'Kamu bayar ke '.WhatsAppMessageFormat::text($d->person_name).' ').WhatsAppMessageFormat::money($d->remaining_amount).' ('.$when($d->due_date).')')->implode("\n");
        }
        $sections[] = '_Matikan pengingat: ketik *stop pengingat*._';

        return WhatsAppMessageFormat::message('Jatuh tempo', ...$sections);
    }

    /**
     * Pengingat bulanan: nilai RDPU/deposito yang sudah lebih dari 30 hari belum dikoreksi.
     * Dikirim sekali per bulan lewat jalur pengingat jatuh tempo.
     */
    public function assetUpdateReminder(User $user, ?CarbonImmutable $today = null): ?string
    {
        $today ??= WhatsAppMessageFormat::today();
        $cutoff = $today->subDays(30);
        $stale = Asset::where('user_id', $user->id)->whereIn('type', ['rdpu', 'deposit'])
            ->with(['prices' => fn ($q) => $q->latest('captured_at')->limit(1)])
            ->get()
            ->filter(fn (Asset $asset) => ($asset->prices->first()?->captured_at ?? $asset->created_at)->lt($cutoff))
            ->take(5);
        if ($stale->isEmpty()) {
            return null;
        }

        return WhatsAppMessageFormat::message(
            'Cek nilai aset',
            'Udah sebulan lebih nilai aset ini belum diperbarui:',
            $stale->map(fn (Asset $a) => '• '.WhatsAppMessageFormat::text($a->name))->implode("\n"),
            'Buka Ledger → *Aset*, lalu isi saldo terbaru dari aplikasinya biar kekayaan bersihmu akurat.',
            '_Matikan pengingat: ketik *stop pengingat*._',
        );
    }

    private function budgetsFor(User $user, CarbonImmutable $today)
    {
        $start = $today->startOfMonth();
        $children = $user->categories()->whereNotNull('parent_id')->pluck('parent_id', 'id');

        return Budget::with('category:id,name')->where('user_id', $user->id)->where('period', 'monthly')
            ->whereDate('start_date', $start->toDateString())->get()
            ->map(function ($budget) use ($user, $start, $children) {
                $spent = DecimalMath::add((string) $user->transactions()->whereNull('financial_purpose')->where('type', 'expense')
                    ->whereIn('category_id', Category::descendantIdsFrom($children, (int) $budget->category_id))
                    ->whereBetween('date', [$start->toDateString(), $start->endOfMonth()->toDateString()])->sum('amount'), '0.00');
                $limit = (string) $budget->amount_limit;
                $percent = (float) $limit > 0 ? (int) floor((float) $spent / (float) $limit * 100) : 0;

                return ['id' => $budget->id, 'name' => $budget->category?->name ?? 'Anggaran', 'spent' => $spent, 'limit' => $limit, 'percent' => $percent];
            })->sortByDesc('percent')->values();
    }
}
