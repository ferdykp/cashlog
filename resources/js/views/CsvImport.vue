<script setup>
import { computed, onMounted, ref } from "vue";
import { storeToRefs } from "pinia";
import { Check, FileSpreadsheet, Loader2, Upload } from "@lucide/vue";
import api from "@/lib/axios";
import PageHeader from "@/components/ui/PageHeader.vue";
import EmptyState from "@/components/ui/EmptyState.vue";
import { useAccountStore } from "@/stores/account";
import { useCategoryStore } from "@/stores/category";
import { useNotificationStore } from "@/stores/notification";
import { formatRupiah } from "@/utils/formatters";

const notify = useNotificationStore();
const accountStore = useAccountStore();
const categoryStore = useCategoryStore();
const { accounts } = storeToRefs(accountStore);
const wallets = computed(() => accounts.value.filter((a) => !a.is_archived));

const accountId = ref("");
const file = ref(null);
const rows = ref([]);
const meta = ref(null);
const loading = ref(false);
const saving = ref(false);
const done = ref(null);

const selected = computed(() => rows.value.filter((r) => r.picked));
const totals = computed(() => ({
    income: selected.value.filter((r) => r.type === "income").reduce((s, r) => s + Number(r.amount), 0),
    expense: selected.value.filter((r) => r.type === "expense").reduce((s, r) => s + Number(r.amount), 0),
}));
const categoriesFor = (type) => categoryStore.categories.filter((c) => c.type === type);

function onFile(event) {
    file.value = event.target.files?.[0] || null;
}
async function preview() {
    if (!file.value || !accountId.value) return;
    loading.value = true;
    done.value = null;
    try {
        const form = new FormData();
        form.append("file", file.value);
        form.append("account_id", accountId.value);
        const { data } = await api.post("/api/imports/csv/preview", form);
        meta.value = data.data;
        // Yang kemungkinan dobel gak dicentang dulu.
        rows.value = data.data.rows.map((row) => ({ ...row, picked: !row.duplicate, category_id: row.category_id || "" }));
    } catch (error) {
        notify.notify({ message: error.response?.data?.message || "File-nya belum bisa dibaca.", type: "error" });
    } finally {
        loading.value = false;
    }
}
async function commit() {
    if (!selected.value.length || saving.value) return;
    saving.value = true;
    try {
        const payload = selected.value.map(({ date, note, amount, type, category_id }) => ({ date, note, amount, type, category_id: category_id || null }));
        const { data } = await api.post("/api/imports/csv/commit", { account_id: accountId.value, rows: payload });
        done.value = data.created;
        rows.value = [];
        meta.value = null;
        accountStore.fetchAccounts();
    } catch (error) {
        notify.notify({ message: error.response?.data?.message || "Impor belum berhasil. Coba lagi ya.", type: "error" });
    } finally {
        saving.value = false;
    }
}
function toggleAll(value) {
    rows.value.forEach((r) => (r.picked = value));
}

onMounted(() => {
    if (!accounts.value.length) accountStore.fetchAccounts();
    if (!categoryStore.categories.length) categoryStore.fetchCategories();
});
</script>

<template>
    <div class="app-page">
        <PageHeader title="Impor mutasi" subtitle="Masukin banyak transaksi sekaligus dari file CSV mutasi bank." />

        <section class="card card-lg grid gap-4">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <label class="field"><span>Masuk ke dompet</span>
                    <select v-model="accountId" required>
                        <option value="" disabled>Pilih rekening</option>
                        <option v-for="a in wallets" :key="a.id" :value="a.id">{{ a.name }}</option>
                    </select>
                </label>
                <label class="field"><span>File CSV</span><input type="file" accept=".csv,text/csv,text/plain" @change="onFile" /></label>
            </div>
            <p class="text-xs text-muted">Download mutasi dari internet banking (KlikBCA, Livin', BRImo, Jago, dll.) dalam format CSV. Aku cari sendiri kolom tanggal, keterangan, dan nominalnya.</p>
            <button type="button" class="btn btn-primary justify-self-start" :disabled="!file || !accountId || loading" @click="preview"><Loader2 v-if="loading" class="animate-spin" aria-hidden="true" /><Upload v-else aria-hidden="true" />Baca file</button>
        </section>

        <p v-if="done !== null" role="status" class="notice notice-success"><Check aria-hidden="true" />{{ done }} transaksi masuk ke Aktivitas.{{ done === 0 ? " Semuanya udah pernah diimpor sebelumnya." : "" }}</p>

        <section v-if="meta" class="card card-lg">
            <div class="card-head">
                <h2 class="card-title">Cek dulu sebelum disimpan</h2>
                <span class="card-sub">{{ rows.length }} baris<template v-if="meta.duplicates"> · {{ meta.duplicates }} kayaknya udah pernah dicatat</template><template v-if="meta.skipped"> · {{ meta.skipped }} dilewati</template></span>
            </div>
            <EmptyState v-if="!rows.length" compact title="Gak ada transaksi yang kebaca" text="Coba file lain, atau pastikan ada kolom tanggal dan nominal." />
            <template v-else>
                <div class="mb-3 flex flex-wrap gap-2 text-xs">
                    <button type="button" class="chip" @click="toggleAll(true)">Centang semua</button>
                    <button type="button" class="chip" @click="toggleAll(false)">Kosongkan</button>
                </div>
                <div class="csv-table-wrap">
                    <table class="csv-table">
                        <thead><tr><th scope="col"><span class="sr-only">Pilih</span></th><th scope="col">Tanggal</th><th scope="col">Keterangan</th><th scope="col">Kategori</th><th scope="col" class="text-right">Nominal</th></tr></thead>
                        <tbody>
                            <tr v-for="row in rows" :key="row.index" :class="{ 'is-off': !row.picked }">
                                <td><input v-model="row.picked" type="checkbox" :aria-label="`Impor ${row.note || 'baris'} ${row.date}`" /></td>
                                <td class="whitespace-nowrap">{{ row.date }}</td>
                                <td><span class="block max-w-[320px] truncate">{{ row.note || "–" }}</span><small v-if="row.duplicate" class="text-warn">mungkin dobel</small></td>
                                <td>
                                    <select v-model="row.category_id" class="input csv-select" :aria-label="`Kategori ${row.note}`">
                                        <option value="">Tanpa kategori</option>
                                        <option v-for="c in categoriesFor(row.type)" :key="c.id" :value="c.id">{{ c.name }}</option>
                                    </select>
                                </td>
                                <td class="money whitespace-nowrap text-right" :class="row.type === 'income' ? 'text-pos' : ''">{{ row.type === "income" ? "+" : "−" }}{{ formatRupiah(row.amount, 0) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                    <span class="text-sm text-muted"><FileSpreadsheet aria-hidden="true" class="inline h-4 w-4" /> {{ selected.length }} dipilih · masuk {{ formatRupiah(totals.income, 0) }} · keluar {{ formatRupiah(totals.expense, 0) }}</span>
                    <button type="button" class="btn btn-primary" :disabled="!selected.length || saving" @click="commit"><Loader2 v-if="saving" class="animate-spin" aria-hidden="true" />Simpan {{ selected.length }} transaksi</button>
                </div>
                <p class="mt-2 text-xs text-faint">Saldo dompet ikut berubah sesuai transaksi yang diimpor. File yang sama aman diimpor ulang, yang udah masuk gak bakal dobel.</p>
            </template>
        </section>
    </div>
</template>

<style scoped>
.csv-table-wrap { overflow-x: auto; }
.csv-table { width: 100%; border-collapse: collapse; font-size: 13px; }
.csv-table th { text-align: left; font-weight: 500; color: var(--muted); padding: 6px 8px; border-bottom: 1px solid var(--line); }
.csv-table td { padding: 8px; border-bottom: 1px solid var(--line); vertical-align: middle; }
.csv-table tr.is-off td { opacity: 0.45; }
.csv-select { min-width: 140px; height: 36px; font-size: 12px; }
</style>
