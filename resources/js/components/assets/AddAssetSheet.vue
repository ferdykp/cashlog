<script setup>
import { computed, ref, watch } from "vue";
import { Loader2 } from "@lucide/vue";
import api from "@/lib/axios";
import Sheet from "@/components/ui/Sheet.vue";
import MoneyInput from "@/components/MoneyInput.vue";
import { useNotificationStore } from "@/stores/notification";
import { formatRupiah } from "@/utils/formatters";
import { localDate } from "@/utils/dates";
import { multiplyDecimal } from "@/utils/decimal";
import { KINDS, shortDateTime } from "./assetMath";

const props = defineProps({
    open: { type: Boolean, default: false },
    wallets: { type: Array, default: () => [] },
    market: { type: Object, default: () => ({}) },
});
const emit = defineEmits(["close", "saved"]);
const notify = useNotificationStore();

const blank = () => ({
    kind: "gold_physical",
    source: "existing",
    name: "",
    quantity: "",
    cost: "",
    value: "",
    amount: "",
    account_id: "",
    date: localDate(),
    start_date: localDate(),
    maturity_date: "",
    annual_yield: "",
});
const form = ref(blank());
const saving = ref(false);
const errors = ref({});

watch(
    () => props.open,
    (open) => {
        if (!open) return;
        form.value = blank();
        form.value.account_id = props.wallets[0]?.id ?? "";
        errors.value = {};
    },
);

const kind = computed(() => KINDS.find((k) => k.key === form.value.kind));
const isGold = computed(() => kind.value.type === "gold");
const isNew = computed(() => form.value.source === "new");
const marketPrice = computed(() => (form.value.kind === "gold_digital" ? props.market?.gold_spot || props.market?.gold_buyback : props.market?.gold_buyback || props.market?.gold_spot) || null);
const preview = computed(() => {
    if (!isGold.value || !marketPrice.value || !Number(form.value.quantity)) return null;
    return multiplyDecimal(form.value.quantity, marketPrice.value.price, 8, 2, 2);
});
const placeholderName = computed(() => ({ gold_physical: "Emas Antam", gold_digital: "Tabungan Emas Pegadaian", rdpu: "RDPU Bibit", deposit: "Deposito BCA" })[form.value.kind]);

function payload() {
    const f = form.value;
    const base = { type: kind.value.type, name: f.name.trim() || placeholderName.value, ownership_source: f.source };
    if (isGold.value) base.storage_type = kind.value.storage;
    if (f.kind === "rdpu" && f.annual_yield !== "") base.annual_yield = f.annual_yield;
    if (f.kind === "deposit") Object.assign(base, { start_date: f.start_date, maturity_date: f.maturity_date });
    if (!isNew.value) {
        Object.assign(base, { initial_date: f.kind === "deposit" ? f.start_date : f.date });
        if (f.cost !== "" && Number(f.cost) > 0) base.initial_cost_basis = f.cost;
        if (isGold.value) base.initial_quantity = f.quantity;
        else Object.assign(base, { opening_mode: "value_only", initial_current_value: f.value });
        return base;
    }
    Object.assign(base, { purchase_amount: f.amount, purchase_cash_account_id: f.account_id || null, purchase_date: f.kind === "deposit" ? f.start_date : f.date });
    if (isGold.value) base.purchase_quantity = f.quantity;

    return base;
}

async function save() {
    if (saving.value) return;
    saving.value = true;
    errors.value = {};
    try {
        const { data } = await api.post("/api/assets", payload());
        notify.notify({ message: isNew.value ? "Aset tersimpan, saldo dompet udah dipotong." : "Aset tersimpan. Saldo dompet gak berubah." });
        emit("saved", data.data);
    } catch (err) {
        errors.value = err.response?.data?.errors || {};
        notify.notify({ type: "error", message: Object.values(errors.value)[0]?.[0] || err.response?.data?.message || "Belum kesimpen. Coba lagi sebentar ya." });
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <Sheet :open="open" title="Tambah aset" @close="emit('close')">
        <form id="add-asset-form" class="grid gap-4" @submit.prevent="save">
            <fieldset class="grid gap-2">
                <legend class="field-label">Jenisnya apa?</legend>
                <div class="asset-kinds">
                    <button v-for="k in KINDS" :key="k.key" type="button" class="chip" :aria-pressed="form.kind === k.key" @click="form.kind = k.key">{{ k.label }}</button>
                </div>
            </fieldset>

            <div class="asset-source" role="radiogroup" aria-label="Asal aset">
                <button type="button" role="radio" class="asset-source-opt" :aria-checked="!isNew" @click="form.source = 'existing'">
                    <b>Udah aku punya</b><small>Saldo dompet gak dipotong</small>
                </button>
                <button type="button" role="radio" class="asset-source-opt" :aria-checked="isNew" @click="form.source = 'new'">
                    <b>Beli baru</b><small>Ambil dari dompet</small>
                </button>
            </div>

            <label class="field"><span>Nama (opsional)</span><input v-model="form.name" maxlength="160" :placeholder="placeholderName" /></label>

            <label v-if="isGold" class="field">
                <span>Berapa gram?</span>
                <span class="asset-unit-input"><input v-model="form.quantity" required inputmode="decimal" type="number" min="0.0001" step="any" placeholder="10" /><i>gram</i></span>
                <small v-if="errors.initial_quantity || errors.purchase_quantity" class="field-error">{{ (errors.initial_quantity || errors.purchase_quantity)[0] }}</small>
            </label>

            <label v-if="!isNew && !isGold" class="field">
                <span>{{ form.kind === "rdpu" ? "Saldo sekarang (lihat di aplikasinya)" : "Nominal deposito sekarang" }}</span>
                <MoneyInput v-model="form.value" required placeholder="10.000.000" class="money" />
            </label>

            <label v-if="!isNew" class="field">
                <span>Modal dulu (opsional, boleh kira-kira)</span>
                <MoneyInput v-model="form.cost" placeholder="Kosongin kalau lupa" class="money" />
            </label>

            <template v-if="isNew">
                <label class="field"><span>{{ isGold ? "Harga belinya total" : "Nominal yang disetor" }}</span><MoneyInput v-model="form.amount" required placeholder="1.900.000" class="money" /></label>
                <label class="field">
                    <span>Bayar dari</span>
                    <select v-model="form.account_id" required>
                        <option v-for="w in wallets" :key="w.id" :value="w.id">{{ w.name }} · {{ formatRupiah(w.balance, 0) }}</option>
                    </select>
                </label>
            </template>

            <div v-if="form.kind === 'deposit'" class="grid grid-cols-2 gap-3">
                <label class="field"><span>Mulai</span><input v-model="form.start_date" type="date" required /></label>
                <label class="field"><span>Jatuh tempo</span><input v-model="form.maturity_date" type="date" required :min="form.start_date" /></label>
            </div>
            <label v-else-if="isNew" class="field"><span>Tanggal beli</span><input v-model="form.date" type="date" required /></label>

            <label v-if="form.kind === 'rdpu'" class="field">
                <span>Perkiraan imbal hasil per tahun (opsional)</span>
                <span class="asset-unit-input"><input v-model="form.annual_yield" inputmode="decimal" type="number" min="0" max="100" step="0.01" placeholder="4,5" /><i>%</i></span>
                <small class="field-hint">Biar nilainya naik pelan-pelan tiap hari. Kamu tetap bisa koreksi kapan aja.</small>
            </label>

            <div v-if="isGold" class="asset-preview">
                <template v-if="preview">
                    <span class="text-xs text-muted">Nilai sekarang</span>
                    <b class="money">{{ formatRupiah(preview, 0) }}</b>
                    <small class="text-xs text-muted">
                        {{ form.kind === "gold_digital" && marketPrice?.source !== "Logam Mulia (buyback)" ? "Estimasi harga emas dunia" : "Harga buyback Logam Mulia" }}
                        {{ formatRupiah(marketPrice.price, 0) }}/gr, per {{ shortDateTime(marketPrice.captured_at) }}.
                        <template v-if="!isNew && !Number(form.cost)">Modal kosong? Untung/rugi dihitung mulai hari ini.</template>
                    </small>
                </template>
                <small v-else class="text-xs text-muted">{{ marketPrice ? "Isi gramnya, nanti nilainya langsung kehitung." : "Harga emas hari ini belum ada. Simpan dulu, nanti kamu bisa isi harganya sendiri." }}</small>
            </div>
        </form>
        <template #footer>
            <button type="button" class="btn btn-secondary" @click="emit('close')">Batal</button>
            <button type="submit" form="add-asset-form" class="btn btn-primary" :disabled="saving"><Loader2 v-if="saving" class="animate-spin" aria-hidden="true" />Simpan aset</button>
        </template>
    </Sheet>
</template>

<style scoped>
.asset-kinds { display: flex; flex-wrap: wrap; gap: 8px; }
.asset-source { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.asset-source-opt { display: grid; gap: 2px; padding: 12px 14px; border: 1px solid var(--line); border-radius: 16px; background: var(--surface-2, transparent); color: inherit; text-align: left; cursor: pointer; }
.asset-source-opt small { color: var(--muted); font-size: 12px; }
.asset-source-opt[aria-checked="true"] { border-color: var(--accent); box-shadow: inset 0 0 0 1px var(--accent); }
.asset-unit-input { position: relative; display: block; }
.asset-unit-input input { width: 100%; padding-right: 3.5rem; }
.asset-unit-input i { position: absolute; right: 14px; top: 50%; transform: translateY(-50%); font-style: normal; font-size: 13px; color: var(--muted); }
.asset-preview { display: grid; gap: 4px; padding: 14px; border-radius: 16px; background: var(--pos-soft); }
.asset-preview b { font-size: 22px; font-family: var(--ff-display); }
</style>
