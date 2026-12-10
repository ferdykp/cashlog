<script setup>
import { computed, ref, watch } from "vue";
import { ArrowLeft, ChevronRight, Loader2, Minus, Plus, RefreshCw, Trash2 } from "@lucide/vue";
import api from "@/lib/axios";
import Sheet from "@/components/ui/Sheet.vue";
import MoneyInput from "@/components/MoneyInput.vue";
import { useNotificationStore } from "@/stores/notification";
import { askConfirm } from "@/composables/useConfirm";
import { formatQuantity, formatRupiah } from "@/utils/formatters";
import { localDate } from "@/utils/dates";
import { currentValue, kindMeta, kindOf, pieces, priceNote, profitOf, shortDate } from "./assetMath";

const props = defineProps({
    asset: { type: Object, default: null },
    wallets: { type: Array, default: () => [] },
    market: { type: Object, default: () => ({}) },
});
const emit = defineEmits(["close", "changed", "deleted"]);
const notify = useNotificationStore();

const mode = ref("view"); // view | add | sell | price | yield
const saving = ref(false);
const form = ref({});

watch(
    () => props.asset?.id,
    () => (mode.value = "view"),
);

const isGold = computed(() => props.asset?.type === "gold");
const kind = computed(() => (props.asset ? kindOf(props.asset) : "gold_physical"));
const value = computed(() => (props.asset ? currentValue(props.asset) : "0"));
const profit = computed(() => (props.asset ? profitOf(props.asset) : null));
const rows = computed(() => (props.asset && isGold.value ? pieces(props.asset) : []));
const autoMarket = computed(() => (kind.value === "gold_digital" ? props.market?.gold_spot || props.market?.gold_buyback : props.market?.gold_buyback || props.market?.gold_spot) || null);
const title = computed(() => ({ view: props.asset?.name, add: isGold.value ? "Tambah gram" : "Tambah saldo", sell: isGold.value ? "Jual / kurangi" : "Cairkan", price: isGold.value ? "Isi harga manual" : "Perbarui nilai", yield: "Perkiraan imbal hasil" })[mode.value] || "");
const subtitle = computed(() => {
    if (!props.asset || mode.value !== "view") return props.asset?.name || "";
    if (isGold.value) return `${formatQuantity(props.asset.quantity || "0", 4)} gram · nilai sekarang`;
    return `${kindMeta(props.asset).label} · nilai sekarang`;
});

function start(next) {
    const today = localDate();
    const wallet = props.wallets[0]?.id ?? "";
    form.value = {
        add: { quantity: "", amount: "", paid: "wallet", account_id: wallet, date: today },
        sell: { quantity: "", amount: "", account_id: wallet, date: today },
        price: { price: isGold.value ? props.asset.latest_price?.split(".")[0] || "" : props.asset.estimated_value || "" },
        yield: { annual_yield: props.asset.annual_yield ? String(Number(props.asset.annual_yield)) : "" },
    }[next];
    mode.value = next;
}

async function run(request, message) {
    if (saving.value) return;
    saving.value = true;
    try {
        await request();
        notify.notify({ message });
        mode.value = "view";
        emit("changed");
    } catch (err) {
        const errors = err.response?.data?.errors;
        notify.notify({ type: "error", message: (errors && Object.values(errors)[0]?.[0]) || err.response?.data?.message || "Belum berhasil. Coba lagi ya." });
    } finally {
        saving.value = false;
    }
}

function submit() {
    const a = props.asset;
    const f = form.value;
    if (mode.value === "add") {
        const cashDebited = f.paid === "wallet";
        return run(
            () =>
                api.post(`/api/assets/${a.id}/transactions`, {
                    type: isGold.value ? "purchase" : "subscription",
                    status: isGold.value ? "settled" : "confirmed",
                    amount: f.amount,
                    quantity: isGold.value ? f.quantity : null,
                    cash_debited: cashDebited,
                    cash_account_id: cashDebited ? f.account_id : null,
                    transaction_date: f.date,
                }),
            cashDebited ? "Tersimpan, saldo dompet udah dipotong." : "Tersimpan. Saldo dompet gak berubah.",
        );
    }
    if (mode.value === "sell") {
        return run(
            () =>
                api.post(`/api/assets/${a.id}/transactions`, {
                    type: isGold.value ? "sale" : "redemption",
                    status: "settled",
                    amount: f.amount,
                    quantity: isGold.value ? f.quantity : null,
                    cash_account_id: f.account_id,
                    transaction_date: f.date,
                }),
            "Tersimpan, uangnya masuk ke dompet.",
        );
    }
    if (mode.value === "price") {
        return run(() => api.post(`/api/assets/${a.id}/prices`, { price: f.price, source: "manual" }), isGold.value ? "Harga diperbarui. Harga otomatis dimatikan buat aset ini." : "Nilai diperbarui.");
    }
    if (mode.value === "yield") {
        return run(
            () =>
                api.put(`/api/assets/${a.id}`, {
                    name: a.name,
                    provider: a.provider,
                    identifier: a.identifier,
                    storage_type: a.storage_type,
                    start_date: a.start_date,
                    maturity_date: a.maturity_date,
                    annual_yield: f.annual_yield === "" ? null : f.annual_yield,
                }),
            "Perkiraan imbal hasil disimpan.",
        );
    }
}

function useAuto() {
    run(() => api.post(`/api/assets/${props.asset.id}/auto-price`), "Balik pakai harga otomatis.");
}

async function remove() {
    const a = props.asset;
    if (!(await askConfirm(`Hapus ${a.name}? Semua riwayatnya ikut terhapus dan saldo dompet dari pembelian/penjualannya dikembalikan.`))) return;
    try {
        await api.delete(`/api/assets/${a.id}`);
        notify.notify({ message: "Aset dihapus." });
        emit("deleted");
    } catch (err) {
        notify.notify({ type: "error", message: err.response?.data?.message || "Belum bisa dihapus." });
    }
}
</script>

<template>
    <Sheet :open="!!asset" :title="title" :subtitle="subtitle" @close="emit('close')">
        <template v-if="asset && mode === 'view'">
            <div class="asset-detail">
                <div class="asset-detail-value money">{{ formatRupiah(value, 0) }}</div>
                <div class="asset-detail-row">
                    <span class="text-muted">Modal {{ asset.cost_basis_known && Number(asset.cost_basis) > 0 ? formatRupiah(asset.cost_basis, 0) : "belum diisi" }}</span>
                    <span v-if="profit" class="money" :class="Number(profit.amount) >= 0 ? 'text-pos' : 'text-neg'">{{ Number(profit.amount) >= 0 ? "+" : "" }}{{ formatRupiah(profit.amount, 0) }} ({{ profit.percent }}%)</span>
                </div>
                <p class="text-xs text-muted">{{ priceNote(asset) }}</p>
                <p v-if="asset.maturity_date" class="text-xs text-muted">Mulai {{ shortDate(asset.start_date, true) }} · cair {{ shortDate(asset.maturity_date, true) }}</p>

                <div class="asset-detail-actions">
                    <button v-if="asset.type !== 'deposit'" type="button" class="btn btn-primary" @click="start('add')"><Plus aria-hidden="true" />{{ isGold ? "Tambah gram" : "Tambah saldo" }}</button>
                    <button type="button" class="btn btn-secondary" @click="start('sell')"><Minus aria-hidden="true" />{{ isGold ? "Jual / kurangi" : "Cairkan" }}</button>
                </div>

                <section v-if="rows.length" class="asset-detail-block">
                    <h3 class="field-label">Keping yang kamu punya</h3>
                    <ul class="list">
                        <li v-for="row in rows" :key="row.id" class="list-row">
                            <span class="list-row-main">
                                <span class="list-row-title">{{ formatQuantity(row.quantity, 4) }} gr</span>
                                <span class="text-xs text-muted">{{ row.opening ? "udah punya" : `beli ${shortDate(row.date)}` }}</span>
                            </span>
                            <span class="list-row-amount money text-sm">{{ row.amount && Number(row.amount) > 0 ? formatRupiah(row.amount, 0) : "modal kira-kira" }}</span>
                        </li>
                    </ul>
                </section>

                <section class="asset-detail-block">
                    <h3 class="field-label">{{ isGold ? "Harga gak pas?" : "Nilainya udah beda?" }}</h3>
                    <div class="asset-detail-actions">
                        <button type="button" class="btn btn-secondary btn-sm" @click="start('price')">{{ isGold ? "Isi harga manual" : "Isi nilai sekarang" }}</button>
                        <button v-if="isGold && !asset.auto_price && autoMarket" type="button" class="btn btn-secondary btn-sm" :disabled="saving" @click="useAuto"><RefreshCw aria-hidden="true" />Pakai harga otomatis</button>
                        <button v-if="asset.type === 'rdpu'" type="button" class="btn btn-secondary btn-sm" @click="start('yield')">Atur imbal hasil</button>
                    </div>
                    <p v-if="!isGold" class="text-xs text-faint">Buka aplikasi tempat kamu nabung, lihat saldo terbarunya, lalu isi di sini. Aku ingetin lewat WA tiap bulan kalau pengingat nyala.</p>
                </section>

                <router-link :to="{ path: '/aset/lanjutan', query: { asset: asset.id } }" class="asset-advanced card-link">
                    <span><b>Mode lanjutan</b><small class="text-xs text-muted">Riwayat beli/jual lengkap, unit RDPU, alokasi ke target</small></span>
                    <ChevronRight aria-hidden="true" />
                </router-link>
            </div>
        </template>

        <form v-else-if="asset" id="asset-action-form" class="grid gap-4" @submit.prevent="submit">
            <template v-if="mode === 'add'">
                <div v-if="isGold" class="seg" role="group" aria-label="Asal emas">
                    <button type="button" class="seg-item" :aria-pressed="form.paid === 'wallet'" @click="form.paid = 'wallet'">Beli baru</button>
                    <button type="button" class="seg-item" :aria-pressed="form.paid === 'none'" @click="form.paid = 'none'">Udah aku punya</button>
                </div>
                <label v-if="isGold" class="field"><span>Berapa gram?</span><input v-model="form.quantity" required type="number" inputmode="decimal" min="0.0001" step="any" placeholder="5" /></label>
                <label class="field"><span>{{ isGold ? (form.paid === "wallet" ? "Harga beli total" : "Modal (boleh kira-kira)") : "Nominal setor" }}</span><MoneyInput v-model="form.amount" required class="money" placeholder="1.900.000" /></label>
                <label v-if="form.paid === 'wallet'" class="field"><span>Bayar dari</span>
                    <select v-model="form.account_id" required><option v-for="w in wallets" :key="w.id" :value="w.id">{{ w.name }} · {{ formatRupiah(w.balance, 0) }}</option></select>
                </label>
                <label class="field"><span>Tanggal</span><input v-model="form.date" type="date" required /></label>
            </template>

            <template v-else-if="mode === 'sell'">
                <label v-if="isGold" class="field"><span>Berapa gram yang dijual?</span><input v-model="form.quantity" required type="number" inputmode="decimal" min="0.0001" step="any" :max="asset.unallocated_quantity || asset.quantity" :placeholder="formatQuantity(asset.quantity, 4)" /></label>
                <label class="field"><span>{{ isGold ? "Uang yang kamu terima" : "Nominal yang dicairkan" }}</span><MoneyInput v-model="form.amount" required class="money" /></label>
                <label class="field"><span>Masuk ke</span>
                    <select v-model="form.account_id" required><option v-for="w in wallets" :key="w.id" :value="w.id">{{ w.name }} · {{ formatRupiah(w.balance, 0) }}</option></select>
                </label>
                <label class="field"><span>Tanggal</span><input v-model="form.date" type="date" required /></label>
            </template>

            <template v-else-if="mode === 'price'">
                <label class="field"><span>{{ isGold ? "Harga per gram" : "Saldo sekarang" }}</span><MoneyInput v-model="form.price" required class="money" /></label>
                <p v-if="isGold" class="text-xs text-muted">Misal harga buyback di toko emas langgananmu. Setelah diisi, harga otomatis berhenti dipakai buat aset ini sampai kamu pilih "Pakai harga otomatis".</p>
            </template>

            <template v-else-if="mode === 'yield'">
                <label class="field"><span>Perkiraan imbal hasil per tahun (%)</span><input v-model="form.annual_yield" type="number" inputmode="decimal" min="0" max="100" step="0.01" placeholder="4,5" /></label>
                <p class="text-xs text-muted">Lihat di aplikasi reksa dana, biasanya ditulis "return 1 tahun". Kosongin kalau gak mau pakai estimasi.</p>
            </template>
        </form>

        <template #footer>
            <template v-if="mode === 'view'">
                <button type="button" class="btn btn-secondary is-danger mr-auto" @click="remove"><Trash2 aria-hidden="true" />Hapus</button>
                <button type="button" class="btn btn-secondary" @click="emit('close')">Tutup</button>
            </template>
            <template v-else>
                <button type="button" class="btn btn-secondary" @click="mode = 'view'"><ArrowLeft aria-hidden="true" />Balik</button>
                <button type="submit" form="asset-action-form" class="btn btn-primary" :disabled="saving"><Loader2 v-if="saving" class="animate-spin" aria-hidden="true" />Simpan</button>
            </template>
        </template>
    </Sheet>
</template>

<style scoped>
.asset-detail { display: grid; gap: 14px; }
.asset-detail-value { font-family: var(--ff-display); font-size: 32px; font-weight: 600; letter-spacing: -0.03em; }
.asset-detail-row { display: flex; justify-content: space-between; gap: 12px; font-size: 14px; }
.asset-detail-row + p { margin-top: -6px; }
.asset-detail-actions { display: flex; flex-wrap: wrap; gap: 8px; }
.asset-detail-actions .btn:not(.btn-sm) { flex: 1; }
.asset-detail-block { display: grid; gap: 8px; padding-top: 12px; border-top: 1px solid var(--line); }
.asset-detail-block h3 { margin: 0; }
.asset-advanced { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 14px; border: 1px dashed var(--line); border-radius: 16px; color: inherit; text-decoration: none; }
.asset-advanced span { display: grid; gap: 2px; }
</style>
