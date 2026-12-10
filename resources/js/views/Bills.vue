<script setup>
import MoneyInput from "@/components/MoneyInput.vue";
import PageHeader from "@/components/ui/PageHeader.vue";
import EmptyState from "@/components/ui/EmptyState.vue";
import Sheet from "@/components/ui/Sheet.vue";
import { useBills } from "@/composables/useBills";
import { localDate } from "@/utils/dates";
import { Plus, CalendarDays, Check, Trash2, Repeat2, Bell, AlertTriangle, Loader2 } from "@lucide/vue";
import { formatRupiah } from "@/utils/formatters";
const {
    bills,
    accounts,
    loading,
    saving,
    open,
    editing,
    form,
    summary,
    page,
    lastPage,
    loadError,
    load,
    add,
    edit,
    close,
    save,
    paid,
    paying,
    payForm,
    payableAccounts,
    closePay,
    confirmPaid,
    del,
    dueLabel,
} = useBills();

const frequencyLabel = { once: "Sekali", weekly: "Mingguan", monthly: "Bulanan", yearly: "Tahunan" };
const kindLabel = { regular: "Tagihan", installment: "Cicilan", paylater: "Paylater" };
function daysUntil(value) {
    const due = new Date(`${String(value).slice(0, 10)}T00:00:00`);
    const today = new Date(`${localDate()}T00:00:00`);
    return Math.round((due - today) / 86400000);
}
function dueText(bill) {
    if (bill.status === "paid") return `Lunas · ${dueLabel(bill.due_date)}`;
    const days = daysUntil(bill.due_date);
    if (days < 0) return `Telat ${-days} hari`;
    if (days === 0) return "Jatuh tempo hari ini";
    if (days === 1) return "Besok";
    if (days <= 14) return `${days} hari lagi`;
    return dueLabel(bill.due_date);
}
function dueTone(bill) {
    if (bill.status === "paid" || bill.status === "paused") return "";
    const days = daysUntil(bill.due_date);
    if (days < 0) return "is-late";
    if (days <= 3) return "is-soon";
    return "";
}
function dueDay(bill) {
    return new Date(`${String(bill.due_date).slice(0, 10)}T00:00:00`).getDate();
}
function dueMonth(bill) {
    return new Date(`${String(bill.due_date).slice(0, 10)}T00:00:00`).toLocaleDateString("id-ID", { month: "short" });
}
</script>

<template>
    <div class="app-page bills-page">
        <PageHeader title="Tagihan" subtitle="Biaya rutin yang wajib dibayar, biar gak ada yang kelewat.">
            <button type="button" class="btn btn-primary" @click="add"><Plus aria-hidden="true" />Tambah tagihan</button>
        </PageHeader>

        <section class="card card-lg bills-hero" aria-label="Ringkasan tagihan">
            <div class="stat">
                <span class="stat-label">Biaya rutin sebulan</span>
                <i v-if="loading && !bills.length" class="skeleton-block skeleton-line" style="height: 40px; width: 200px" role="status" aria-label="Memuat ringkasan tagihan" />
                <span v-else class="stat-value is-xl money">{{ formatRupiah(summary.monthly_total, 0) }}</span>
            </div>
            <div class="bills-hero-stats">
                <div v-if="summary.installment_count" class="stat"><span class="stat-label">Sisa cicilan & paylater</span><span class="stat-value money">{{ formatRupiah(summary.installment_debt, 0) }}</span></div>
                <div class="stat"><span class="stat-label">Tagihan aktif</span><span class="stat-value">{{ summary.active_count ?? 0 }}</span></div>
                <div class="stat"><span class="stat-label">Lewat tempo</span><span class="stat-value" :class="{ 'text-neg': summary.overdue_count }">{{ summary.overdue_count ?? 0 }}</span></div>
            </div>
        </section>

        <p v-if="summary.overdue_count" role="status" class="notice notice-warn"><AlertTriangle aria-hidden="true" />{{ summary.overdue_count }} tagihan udah lewat jatuh tempo. Cek yang warnanya merah ya.</p>
        <p v-if="summary.auto_pay_attention_count" role="alert" class="notice notice-warn"><AlertTriangle aria-hidden="true" />{{ summary.auto_pay_attention_count }} bayar otomatis perlu dicek. Mungkin saldonya kurang atau dompetnya gak ada.</p>
        <p v-if="loadError" role="alert" class="notice notice-neg">Daftar belum berhasil dimuat. <button type="button" class="link" @click="load(page)">Coba lagi</button></p>

        <section class="card card-lg" :aria-busy="loading" aria-labelledby="bills-title">
            <div class="card-head">
                <h2 id="bills-title" class="card-title">Daftar tagihan</h2>
                <span class="card-sub">Ketuk buat ubah</span>
            </div>
            <div v-if="loading && !bills.length" role="status" aria-label="Memuat daftar tagihan">
                <div v-for="i in 4" :key="i" class="skeleton-row"><i class="skeleton-block skeleton-dot" /><span class="skeleton-copy"><i class="skeleton-block skeleton-line" style="width: 46%" /><i class="skeleton-block skeleton-line" style="width: 72%; height: 8px" /></span><i class="skeleton-block skeleton-line" style="width: 74px" /></div>
            </div>
            <EmptyState v-else-if="!bills.length" art="bill" title="Belum ada tagihan" text="Masukin internet, listrik, langganan, atau cicilan. Nanti aku ingetin pas mau jatuh tempo.">
                <button type="button" class="btn btn-primary btn-sm" @click="add"><Plus aria-hidden="true" />Tambah tagihan</button>
            </EmptyState>
            <ul v-else class="list stagger">
                <li v-for="b in bills" :key="b.id" class="list-row bill-row" :class="{ 'is-paid': b.status === 'paid' }">
                    <button type="button" class="bill-main" @click="edit(b)">
                        <span class="bill-date" :class="dueTone(b)"><b>{{ dueDay(b) }}</b><small>{{ dueMonth(b) }}</small></span>
                        <span class="list-row-main">
                            <span class="list-row-title">{{ b.name }}</span>
                            <span class="bill-meta">
                                <span :class="['bill-due', dueTone(b)]">{{ dueText(b) }}</span>
                                <span v-if="b.installment_count" class="badge badge-info">{{ kindLabel[b.kind] }}{{ b.provider ? ` · ${b.provider}` : "" }} · {{ b.installments_paid }}/{{ b.installment_count }}</span>
                                <span v-if="b.installment_count && b.status !== 'paid'">sisa {{ formatRupiah(b.remaining_debt, 0) }}</span>
                                <span v-else-if="b.frequency !== 'once'" class="inline-flex items-center gap-1"><Repeat2 aria-hidden="true" />{{ frequencyLabel[b.frequency] || b.frequency }}</span>
                                <span v-if="b.reminder_enabled" class="inline-flex items-center gap-1"><Bell aria-hidden="true" />Diingetin</span>
                                <span v-if="b.status === 'paused'" class="badge">Dijeda</span>
                                <span v-if="b.auto_pay_enabled" class="badge badge-accent">Auto bayar · {{ b.auto_pay_account?.name || "dompet hilang" }}</span>
                            </span>
                            <span v-if="b.latest_auto_payment && b.latest_auto_payment.status !== 'paid'" class="text-xs text-neg">
                                {{ b.latest_auto_payment.status === "insufficient_balance" ? "Saldo kurang, nanti dicoba lagi" : "Dompet pembayarannya gak ada" }}
                            </span>
                        </span>
                        <span class="list-row-amount">{{ formatRupiah(b.amount, 0) }}</span>
                    </button>
                    <div class="bill-actions">
                        <button v-if="b.status !== 'paid' && !b.auto_pay_enabled" type="button" class="icon-btn is-sm bill-pay" title="Tandai lunas" :aria-label="`Tandai ${b.name} lunas`" @click="paid(b)"><Check aria-hidden="true" /></button>
                        <button type="button" class="icon-btn is-sm is-danger" title="Hapus" :aria-label="`Hapus ${b.name}`" @click="del(b)"><Trash2 aria-hidden="true" /></button>
                    </div>
                </li>
            </ul>
            <div v-if="lastPage > 1" class="mt-4 flex flex-wrap items-center justify-between gap-3">
                <span class="text-xs text-muted">Halaman {{ page }} dari {{ lastPage }}</span>
                <div class="flex gap-2">
                    <button type="button" class="btn btn-secondary btn-sm" :disabled="loading || page <= 1" @click="load(page - 1)">Sebelumnya</button>
                    <button type="button" class="btn btn-secondary btn-sm" :disabled="loading || page >= lastPage" @click="load(page + 1)">Berikutnya</button>
                </div>
            </div>
            <p class="mt-4 text-xs text-faint">Tandai lunas cuma mengubah status. Auto bayar memotong saldo di Ledger, bukan menarik uang dari bank.</p>
        </section>

        <Sheet :open="open" :title="editing ? 'Ubah tagihan' : 'Tambah tagihan'" @close="close">
            <form id="bill-form" class="grid gap-4" @submit.prevent="save">
                <div class="seg" role="group" aria-label="Jenis tagihan">
                    <button type="button" class="seg-item" :aria-pressed="form.kind === 'regular'" @click="form.kind = 'regular'">Tagihan rutin</button>
                    <button type="button" class="seg-item" :aria-pressed="form.kind === 'installment'" @click="form.kind = 'installment'; form.frequency ||= 'monthly'">Cicilan</button>
                    <button type="button" class="seg-item" :aria-pressed="form.kind === 'paylater'" @click="form.kind = 'paylater'; form.frequency ||= 'monthly'">Paylater</button>
                </div>
                <label class="field"><span>Nama</span><input v-model="form.name" required :placeholder="form.kind === 'regular' ? 'Internet rumah' : form.kind === 'paylater' ? 'Sepatu lari' : 'Cicilan motor'" /></label>
                <label class="field"><span>{{ form.kind === "regular" ? "Nominal" : "Nominal per cicilan" }}</span><MoneyInput v-model="form.amount" required placeholder="350.000" class="money" /></label>
                <div v-if="form.kind !== 'regular'" class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <label class="field"><span>{{ form.kind === "paylater" ? "Aplikasi" : "Lewat" }}</span><input v-model="form.provider" maxlength="80" :placeholder="form.kind === 'paylater' ? 'SPayLater, Kredivo…' : 'Leasing, bank…'" /></label>
                    <label class="field"><span>Tenor (kali)</span><input v-model.number="form.installment_count" required type="number" min="1" max="600" inputmode="numeric" placeholder="12" /></label>
                    <label class="field"><span>Udah dibayar</span><input v-model.number="form.installments_paid" type="number" min="0" :max="form.installment_count || 600" inputmode="numeric" placeholder="0" /></label>
                </div>
                <p v-if="form.kind !== 'regular' && form.installment_count && form.amount" class="text-xs text-muted">Sisa {{ Math.max(0, form.installment_count - (form.installments_paid || 0)) }} kali, total {{ formatRupiah(Number(form.amount) * Math.max(0, form.installment_count - (form.installments_paid || 0)), 0) }}. Pas cicilan terakhir lunas, tagihannya berhenti sendiri.</p>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <label class="field"><span>Jatuh tempo</span><input v-model="form.due_date" required type="date" /></label>
                    <label class="field"><span>Berulang</span>
                        <select v-model="form.frequency" required aria-label="Frekuensi tagihan">
                            <option value="" disabled>Pilih</option>
                            <option value="once">Sekali</option>
                            <option value="weekly">Mingguan</option>
                            <option value="monthly">Bulanan</option>
                            <option value="yearly">Tahunan</option>
                        </select>
                    </label>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <label class="field"><span>Status</span>
                        <select v-model="form.status" required aria-label="Status tagihan">
                            <option value="" disabled>Pilih</option>
                            <option value="active">Aktif</option>
                            <option value="paused">Dijeda</option>
                            <option value="paid" :disabled="form.auto_pay_enabled">Lunas</option>
                        </select>
                    </label>
                    <label class="field"><span>Kategori</span><input v-model="form.category" placeholder="Listrik, internet…" /></label>
                </div>
                <label class="field"><span>Catatan</span><textarea v-model="form.note" rows="2" placeholder="Opsional" /></label>
                <label class="check-row"><input v-model="form.reminder_enabled" type="checkbox" />Ingetin aku pas mau jatuh tempo</label>
                <div class="bill-autopay">
                    <label class="check-row"><input v-model="form.auto_pay_enabled" type="checkbox" />Potong saldo Ledger otomatis saat jatuh tempo</label>
                    <div v-if="form.auto_pay_enabled" class="mt-3 grid gap-2">
                        <label class="field"><span>Bayar dari</span>
                            <select v-model="form.auto_pay_account_id" required>
                                <option value="" disabled>Pilih dompet</option>
                                <option v-for="account in accounts.filter((item) => !item.is_archived && ['cash', 'bank', 'ewallet'].includes(item.type))" :key="account.id" :value="account.id">{{ account.name }} · {{ formatRupiah(account.balance, 0) }}</option>
                            </select>
                        </label>
                        <p class="text-xs leading-relaxed text-muted">Tanggal {{ dueLabel(form.due_date) }}, Ledger mencatat pengeluaran {{ formatRupiah(form.amount, 0) }} dan mengurangi saldonya. Kalau saldo kurang, dicoba lagi otomatis.</p>
                    </div>
                </div>
            </form>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="close">Batal</button>
                <button type="submit" form="bill-form" class="btn btn-primary" :disabled="saving"><Loader2 v-if="saving" class="animate-spin" aria-hidden="true" />{{ editing ? "Simpan perubahan" : "Tambah tagihan" }}</button>
            </template>
        </Sheet>

        <Sheet :open="!!paying" :title="paying ? `Lunasi ${paying.name}` : ''" :subtitle="paying ? formatRupiah(paying.amount, 0) : ''" @close="closePay">
            <form id="pay-form" class="grid gap-4" @submit.prevent="confirmPaid">
                <label class="field"><span>Dibayar dari</span>
                    <select v-model="payForm.account_id" aria-label="Rekening pembayaran">
                        <option v-for="account in payableAccounts()" :key="account.id" :value="account.id">{{ account.name }} · {{ formatRupiah(account.balance, 0) }}</option>
                        <option value="">Jangan catat transaksi (sudah dicatat manual)</option>
                    </select>
                </label>
                <label v-if="payForm.account_id" class="field"><span>Tanggal bayar</span><input v-model="payForm.date" required type="date" /></label>
                <p class="text-xs leading-relaxed text-muted">
                    {{ payForm.account_id ? "Pengeluarannya masuk ke Aktivitas dan saldo dompetnya berkurang." : "Statusnya jadi lunas tanpa mengubah saldo." }}
                    <template v-if="paying && paying.frequency !== 'once'"> Tagihan periode berikutnya langsung disiapkan.</template>
                </p>
            </form>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="closePay">Batal</button>
                <button type="submit" form="pay-form" class="btn btn-primary" :disabled="saving"><Check aria-hidden="true" />Tandai lunas</button>
            </template>
        </Sheet>
    </div>
</template>

<style scoped>
.bills-hero { display: grid; gap: 18px; }
@media (min-width: 768px) { .bills-hero { grid-template-columns: 1fr auto; align-items: end; } }
.bills-hero-stats { display: flex; gap: 28px; }
.bill-row { padding: 0; gap: 4px; }
.bill-main { display: flex; align-items: center; gap: 12px; flex: 1; min-width: 0; padding: 12px 0; border: 0; background: none; color: inherit; text-align: left; cursor: pointer; }
.bill-main:hover .list-row-title { color: var(--accent-ink); }
.bill-row.is-paid .list-row-title, .bill-row.is-paid .list-row-amount { color: var(--muted); }
.bill-date { display: grid; place-items: center; width: 44px; height: 46px; flex: none; border-radius: 14px; background: var(--surface-2); line-height: 1; }
.bill-date b { font-family: var(--ff-display); font-size: 17px; font-weight: 600; }
.bill-date small { font-size: 10px; color: var(--muted); text-transform: lowercase; }
.bill-date.is-soon { background: var(--warn-soft); color: var(--warn); }
.bill-date.is-late { background: var(--neg-soft); color: var(--neg); }
.bill-date.is-soon small, .bill-date.is-late small { color: inherit; }
.bill-meta { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 10px; font-size: 12px; color: var(--muted); }
.bill-meta svg { width: 12px; height: 12px; }
.bill-due.is-soon { color: var(--warn); font-weight: 500; }
.bill-due.is-late { color: var(--neg); font-weight: 500; }
.bill-actions { display: flex; gap: 2px; flex: none; }
.bill-pay:hover { background: var(--pos-soft); color: var(--pos); }
.bill-autopay { padding: 14px; border: 1px solid var(--line); border-radius: 16px; background: var(--surface-2); }
</style>
