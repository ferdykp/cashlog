<script setup>
import { computed, onMounted, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import { storeToRefs } from "pinia";
import { ArrowDownLeft, ArrowUpRight, Check, Loader2, MessageCircle, Plus, Split, Trash2, Undo2 } from "@lucide/vue";
import api from "@/lib/axios";
import MoneyInput from "@/components/MoneyInput.vue";
import PageHeader from "@/components/ui/PageHeader.vue";
import EmptyState from "@/components/ui/EmptyState.vue";
import Sheet from "@/components/ui/Sheet.vue";
import ShareTextSheet from "@/components/debts/ShareTextSheet.vue";
import SplitBillSheet from "@/components/debts/SplitBillSheet.vue";
import { useAccountStore } from "@/stores/account";
import { useNotificationStore } from "@/stores/notification";
import { askConfirm } from "@/composables/useConfirm";
import { formatRupiah } from "@/utils/formatters";
import { localDate } from "@/utils/dates";

const route = useRoute();
const router = useRouter();
const notify = useNotificationStore();
const accountStore = useAccountStore();
const { accounts } = storeToRefs(accountStore);
const wallets = computed(() => accounts.value.filter((a) => !a.is_archived));

const tab = ref("receivable"); // receivable | payable | settled
const debts = ref([]);
const people = ref([]);
const summary = ref({ receivable_total: "0", payable_total: "0", net: "0", overdue_count: 0, people_count: 0 });
const loading = ref(true);
const loadError = ref(false);
const saving = ref(false);

async function load() {
    loading.value = true;
    loadError.value = false;
    try {
        const params = tab.value === "settled" ? { status: "settled" } : { status: "open", direction: tab.value };
        const { data } = await api.get("/api/debts", { params });
        debts.value = data.data;
        summary.value = data.summary;
        people.value = data.people;
    } catch {
        loadError.value = true;
    } finally {
        loading.value = false;
    }
}
watch(tab, load);

// Dikelompokkan per orang supaya kelihatan "Budi total utang berapa".
const groups = computed(() => {
    const map = new Map();
    for (const debt of debts.value) {
        const key = debt.person_name.trim().toLowerCase();
        if (!map.has(key)) map.set(key, { key, name: debt.person_name, phone: debt.person_phone, total: 0, items: [] });
        const group = map.get(key);
        group.items.push(debt);
        group.total += Number(tab.value === "settled" ? debt.amount : debt.remaining_amount);
        group.phone ||= debt.person_phone;
    }
    return [...map.values()].sort((a, b) => b.total - a.total);
});

function daysUntil(value) {
    if (!value) return null;
    return Math.round((new Date(`${value}T00:00:00`) - new Date(`${localDate()}T00:00:00`)) / 86400000);
}
function dueText(debt) {
    if (debt.status === "settled") return "Lunas";
    const days = daysUntil(debt.due_date);
    if (days === null) return "Tanpa jatuh tempo";
    if (days < 0) return `Telat ${-days} hari`;
    if (days === 0) return "Jatuh tempo hari ini";
    if (days === 1) return "Besok";
    return `${days} hari lagi`;
}
function dueTone(debt) {
    const days = daysUntil(debt.due_date);
    if (debt.status === "settled" || days === null) return "";
    return days < 0 ? "text-neg" : days <= 3 ? "text-warn" : "";
}
const initial = (name) => name.trim().charAt(0).toUpperCase();

async function run(action, message) {
    if (saving.value) return false;
    saving.value = true;
    try {
        await action();
        notify.notify({ message });
        await Promise.all([load(), accountStore.fetchAccounts()]);
        return true;
    } catch (error) {
        notify.notify({ message: error.response?.data?.message || "Belum berhasil disimpan. Coba lagi ya.", type: "error" });
        return false;
    } finally {
        saving.value = false;
    }
}

// --- catat / ubah utang ---
const formOpen = ref(false);
const editing = ref(null);
const blank = () => ({ direction: tab.value === "payable" ? "payable" : "receivable", person_name: "", person_phone: "", amount: "", due_date: "", note: "", account_id: "" });
const form = ref(blank());
function openCreate() {
    editing.value = null;
    form.value = blank();
    formOpen.value = true;
}
function openEdit(debt) {
    editing.value = debt;
    form.value = { ...blank(), ...debt, person_phone: debt.person_phone || "", due_date: debt.due_date || "", note: debt.note || "" };
    formOpen.value = true;
}
function pickPerson() {
    const match = people.value.find((p) => p.person_name.toLowerCase() === form.value.person_name.trim().toLowerCase());
    if (match?.person_phone && !form.value.person_phone) form.value.person_phone = match.person_phone;
}
async function saveForm() {
    const payload = { ...form.value, amount: String(form.value.amount || ""), due_date: form.value.due_date || null, person_phone: form.value.person_phone || null, account_id: form.value.account_id || null };
    const ok = await run(
        () => (editing.value ? api.put(`/api/debts/${editing.value.id}`, payload) : api.post("/api/debts", payload)),
        editing.value ? "Catatan diperbarui." : "Utangnya udah dicatat.",
    );
    if (ok) formOpen.value = false;
}

// --- bayar / terima ---
const paying = ref(null);
const payForm = ref({ amount: "", account_id: "", date: localDate() });
function openPay(debt) {
    paying.value = debt;
    payForm.value = { amount: debt.remaining_amount, account_id: debt.account_id || wallets.value[0]?.id || "", date: localDate() };
}
async function confirmPay() {
    const debt = paying.value;
    const ok = await run(
        () => api.post(`/api/debts/${debt.id}/payments`, { ...payForm.value, amount: String(payForm.value.amount), account_id: payForm.value.account_id || null }),
        debt.direction === "receivable" ? "Asik, udah dibayar!" : "Pembayaran utang tercatat.",
    );
    if (ok) paying.value = null;
}
async function undoPayment(debt, payment) {
    if (await askConfirm(`Batalkan pembayaran ${formatRupiah(payment.amount, 0)}? Saldo dompetnya ikut dikembalikan.`))
        run(() => api.delete(`/api/debts/${debt.id}/payments/${payment.id}`), "Pembayaran dibatalkan.");
}
async function remove(debt) {
    if (await askConfirm(`Hapus catatan ${debt.person_name} ${formatRupiah(debt.amount, 0)}? Semua perubahan saldo dari catatan ini ikut dibatalkan.`, { danger: true }))
        run(() => api.delete(`/api/debts/${debt.id}`), "Catatan dihapus.");
}

// --- kirim tagihan ---
const sharing = ref(null);
async function buildReminder(paymentInfo) {
    const { data } = await api.post(`/api/debts/${sharing.value.id}/reminder`, { payment_info: paymentInfo || null });
    return data.text;
}

// --- split bill ---
const splitOpen = ref(false);
function onSplitSaved() {
    splitOpen.value = false;
    tab.value === "receivable" ? load() : (tab.value = "receivable");
    accountStore.fetchAccounts();
}

onMounted(() => {
    load();
    if (!accounts.value.length) accountStore.fetchAccounts();
    if (route.query.split) {
        splitOpen.value = true;
        router.replace({ query: {} });
    }
});
</script>

<template>
    <div class="app-page debts-page">
        <PageHeader title="Patungan & Utang" subtitle="Siapa utang siapa, biar gak canggung nagihnya.">
            <button type="button" class="btn btn-secondary" @click="openCreate"><Plus aria-hidden="true" />Catat utang</button>
            <button type="button" class="btn btn-primary" @click="splitOpen = true"><Split aria-hidden="true" />Bagi tagihan</button>
        </PageHeader>

        <section class="card card-lg debts-hero" aria-label="Ringkasan utang">
            <div class="stat">
                <span class="stat-label"><ArrowDownLeft aria-hidden="true" class="inline h-4 w-4" /> Orang utang ke kamu</span>
                <span class="stat-value is-xl money text-pos">{{ formatRupiah(summary.receivable_total, 0) }}</span>
            </div>
            <div class="stat">
                <span class="stat-label"><ArrowUpRight aria-hidden="true" class="inline h-4 w-4" /> Kamu utang</span>
                <span class="stat-value is-xl money">{{ formatRupiah(summary.payable_total, 0) }}</span>
            </div>
            <p class="text-xs text-muted debts-hero-note">
                {{ summary.people_count ? `${summary.people_count} orang masih ada urusan.` : "Semua beres, gak ada yang nyangkut." }}
                <span v-if="summary.overdue_count" class="text-neg"> {{ summary.overdue_count }} udah lewat jatuh tempo.</span>
            </p>
        </section>

        <div class="seg" role="tablist" aria-label="Jenis catatan">
            <button type="button" role="tab" class="seg-item" :aria-selected="tab === 'receivable'" @click="tab = 'receivable'">Piutang</button>
            <button type="button" role="tab" class="seg-item" :aria-selected="tab === 'payable'" @click="tab = 'payable'">Utangku</button>
            <button type="button" role="tab" class="seg-item" :aria-selected="tab === 'settled'" @click="tab = 'settled'">Lunas</button>
        </div>

        <p v-if="loadError" role="alert" class="notice notice-neg">Daftarnya belum kebuka. <button type="button" class="link" @click="load">Coba lagi</button></p>

        <section class="card card-lg" :aria-busy="loading">
            <div v-if="loading && !debts.length" role="status" aria-label="Memuat">
                <div v-for="i in 3" :key="i" class="skeleton-row"><i class="skeleton-block skeleton-dot" /><span class="skeleton-copy"><i class="skeleton-block skeleton-line" style="width: 40%" /></span><i class="skeleton-block skeleton-line" style="width: 70px" /></div>
            </div>
            <EmptyState v-else-if="!groups.length" art="people" :title="tab === 'payable' ? 'Kamu gak punya utang 🎉' : tab === 'settled' ? 'Belum ada yang lunas' : 'Belum ada piutang'" :text="tab === 'receivable' ? 'Habis nalangin makan bareng? Bagi tagihannya, nanti aku bikinin teks tagihan buat dikirim ke WA.' : 'Catatan yang lunas bakal muncul di sini.'">
                <button v-if="tab === 'receivable'" type="button" class="btn btn-primary btn-sm" @click="splitOpen = true"><Split aria-hidden="true" />Bagi tagihan</button>
            </EmptyState>
            <div v-else class="debt-groups stagger">
                <article v-for="group in groups" :key="group.key" class="debt-group">
                    <header class="debt-person">
                        <span class="debt-avatar" aria-hidden="true">{{ initial(group.name) }}</span>
                        <span class="list-row-main"><b class="list-row-title">{{ group.name }}</b><small class="text-xs text-muted">{{ group.items.length }} catatan</small></span>
                        <span class="list-row-amount money">{{ formatRupiah(group.total, 0) }}</span>
                    </header>
                    <ul class="list">
                        <li v-for="debt in group.items" :key="debt.id" class="list-row debt-row">
                            <button type="button" class="debt-main" @click="openEdit(debt)">
                                <span class="list-row-main">
                                    <span class="list-row-title">{{ debt.split_bill?.title || debt.note || (debt.direction === "receivable" ? "Pinjaman" : "Utang") }}</span>
                                    <span class="text-xs text-muted">
                                        <span v-if="debt.split_bill" class="badge badge-accent mr-1">Patungan</span>
                                        <span :class="dueTone(debt)">{{ dueText(debt) }}</span>
                                        <template v-if="Number(debt.paid_amount) > 0 && debt.status !== 'settled'"> · udah {{ formatRupiah(debt.paid_amount, 0) }} dari {{ formatRupiah(debt.amount, 0) }}</template>
                                    </span>
                                </span>
                                <span class="list-row-amount money">{{ formatRupiah(debt.status === "settled" ? debt.amount : debt.remaining_amount, 0) }}</span>
                            </button>
                            <div class="debt-actions">
                                <button v-if="debt.status === 'open'" type="button" class="icon-btn is-sm" :title="debt.direction === 'receivable' ? 'Kirim tagihan' : 'Kirim kabar'" aria-label="Kirim lewat WhatsApp" @click="sharing = debt"><MessageCircle aria-hidden="true" /></button>
                                <button v-if="debt.status === 'open'" type="button" class="icon-btn is-sm debt-pay" :title="debt.direction === 'receivable' ? 'Udah dibayar' : 'Bayar'" :aria-label="`Tandai ${debt.person_name} bayar`" @click="openPay(debt)"><Check aria-hidden="true" /></button>
                                <button type="button" class="icon-btn is-sm is-danger" title="Hapus" :aria-label="`Hapus catatan ${debt.person_name}`" @click="remove(debt)"><Trash2 aria-hidden="true" /></button>
                            </div>
                            <ul v-if="debt.payments?.length" class="debt-payments">
                                <li v-for="payment in debt.payments" :key="payment.id">
                                    <span>{{ payment.date }} · {{ formatRupiah(payment.amount, 0) }}{{ payment.account_id ? "" : " · tanpa dompet" }}</span>
                                    <button type="button" class="link text-xs" @click="undoPayment(debt, payment)"><Undo2 aria-hidden="true" class="inline h-3 w-3" /> Batalkan</button>
                                </li>
                            </ul>
                        </li>
                    </ul>
                </article>
            </div>
            <p class="mt-4 text-xs text-faint">Minjemin dan dibayar balik gak dihitung sebagai pengeluaran/pemasukan di laporan, cuma mindahin saldo dompet.</p>
        </section>

        <Sheet :open="formOpen" :title="editing ? 'Ubah catatan' : 'Catat utang'" @close="formOpen = false">
            <form id="debt-form" class="grid gap-4" @submit.prevent="saveForm">
                <div v-if="!editing" class="seg" role="group" aria-label="Arah utang">
                    <button type="button" class="seg-item" :aria-pressed="form.direction === 'receivable'" @click="form.direction = 'receivable'">Dia utang ke aku</button>
                    <button type="button" class="seg-item" :aria-pressed="form.direction === 'payable'" @click="form.direction = 'payable'">Aku utang ke dia</button>
                </div>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <label class="field"><span>Nama</span><input v-model="form.person_name" required maxlength="100" list="debt-people" placeholder="Budi" @change="pickPerson" /></label>
                    <label class="field"><span>No. WA (opsional)</span><input v-model="form.person_phone" inputmode="tel" placeholder="0812…" /></label>
                </div>
                <datalist id="debt-people"><option v-for="p in people" :key="p.person_name" :value="p.person_name" /></datalist>
                <label class="field"><span>Nominal</span><MoneyInput v-model="form.amount" required placeholder="100.000" class="money" :disabled="editing && editing.transaction_id" /></label>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <label class="field"><span>Jatuh tempo (opsional)</span><input v-model="form.due_date" type="date" /></label>
                    <label class="field"><span>Buat apa?</span><input v-model="form.note" maxlength="500" placeholder="Tiket konser" /></label>
                </div>
                <label v-if="!editing" class="field"><span>{{ form.direction === "receivable" ? "Uangnya keluar dari" : "Uangnya masuk ke" }}</span>
                    <select v-model="form.account_id">
                        <option value="">Gak lewat dompet, cuma dicatat</option>
                        <option v-for="a in wallets" :key="a.id" :value="a.id">{{ a.name }} · {{ formatRupiah(a.balance, 0) }}</option>
                    </select>
                </label>
                <p v-if="editing && editing.transaction_id" class="text-xs text-muted">Nominal gak bisa diubah karena udah memotong saldo. Hapus lalu catat ulang kalau salah.</p>
            </form>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="formOpen = false">Batal</button>
                <button type="submit" form="debt-form" class="btn btn-primary" :disabled="saving"><Loader2 v-if="saving" class="animate-spin" aria-hidden="true" />Simpan</button>
            </template>
        </Sheet>

        <Sheet :open="!!paying" :title="paying ? (paying.direction === 'receivable' ? `${paying.person_name} bayar` : `Bayar ke ${paying.person_name}`) : ''" :subtitle="paying ? `Sisa ${formatRupiah(paying.remaining_amount, 0)}` : ''" @close="paying = null">
            <form id="debt-pay-form" class="grid gap-4" @submit.prevent="confirmPay">
                <label class="field"><span>Nominal</span><MoneyInput v-model="payForm.amount" required class="money" :max="paying?.remaining_amount" /></label>
                <label class="field"><span>{{ paying?.direction === "receivable" ? "Masuk ke" : "Dibayar dari" }}</span>
                    <select v-model="payForm.account_id">
                        <option v-for="a in wallets" :key="a.id" :value="a.id">{{ a.name }} · {{ formatRupiah(a.balance, 0) }}</option>
                        <option value="">Gak lewat dompet (misal dibayar tunai dan langsung kepakai)</option>
                    </select>
                </label>
                <label class="field"><span>Tanggal</span><input v-model="payForm.date" type="date" required /></label>
            </form>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="paying = null">Batal</button>
                <button type="submit" form="debt-pay-form" class="btn btn-primary" :disabled="saving"><Check aria-hidden="true" />Simpan</button>
            </template>
        </Sheet>

        <ShareTextSheet :open="!!sharing" :title="sharing?.direction === 'payable' ? `Kabarin ${sharing?.person_name}` : `Tagih ${sharing?.person_name || ''}`" :phone="sharing?.person_phone || ''" :build="buildReminder" @close="sharing = null" />
        <SplitBillSheet :open="splitOpen" :people="people" :accounts="wallets" @close="splitOpen = false" @saved="onSplitSaved" />
    </div>
</template>

<style scoped>
.debts-hero { display: grid; gap: 18px; }
@media (min-width: 768px) { .debts-hero { grid-template-columns: 1fr 1fr; } }
.debts-hero-note { grid-column: 1 / -1; margin: 0; }
.debt-groups { display: grid; gap: 18px; }
.debt-person { display: flex; align-items: center; gap: 12px; padding-bottom: 6px; border-bottom: 1px solid var(--line); }
.debt-avatar { display: grid; place-items: center; width: 38px; height: 38px; flex: none; border-radius: 999px; background: var(--accent-soft, var(--surface-2)); color: var(--accent-ink, var(--ink)); font-weight: 600; }
.debt-row { flex-wrap: wrap; padding: 0; gap: 4px; }
.debt-main { display: flex; align-items: center; gap: 12px; flex: 1; min-width: 0; padding: 10px 0 10px 50px; border: 0; background: none; color: inherit; text-align: left; cursor: pointer; }
.debt-actions { display: flex; gap: 2px; flex: none; }
.debt-pay:hover { background: var(--pos-soft); color: var(--pos); }
.debt-payments { flex-basis: 100%; margin: -4px 0 8px 50px; padding: 0; list-style: none; font-size: 12px; color: var(--muted); }
.debt-payments li { display: flex; gap: 10px; align-items: center; }
</style>
