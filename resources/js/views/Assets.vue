<script setup>
import { computed, onMounted, ref } from "vue";
import { useRoute, useRouter } from "vue-router";
import { storeToRefs } from "pinia";
import { AlertCircle, ChevronRight, Plus, TrendingDown, TrendingUp } from "@lucide/vue";
import api from "@/lib/axios";
import PageHeader from "@/components/ui/PageHeader.vue";
import EmptyState from "@/components/ui/EmptyState.vue";
import AddAssetSheet from "@/components/assets/AddAssetSheet.vue";
import AssetDetailSheet from "@/components/assets/AssetDetailSheet.vue";
import { useAccountStore } from "@/stores/account";
import { formatRupiah } from "@/utils/formatters";
import { compactRupiah, currentValue, kindMeta, kindOf, needsUpdate, profitOf, subtitle, totals } from "@/components/assets/assetMath";

const route = useRoute();
const router = useRouter();
const accountStore = useAccountStore();
const { accounts } = storeToRefs(accountStore);
const wallets = computed(() => accounts.value.filter((a) => !a.is_archived));

const assets = ref([]);
const netWorth = ref(null);
const market = ref({});
const loading = ref(true);
const loadError = ref(false);
const adding = ref(false);
const selectedId = ref(null);

// Aset yang sudah habis dijual tetap ada di mode lanjutan, tapi gak menuh-menuhin daftar.
const held = computed(() => assets.value.filter((a) => Number(currentValue(a)) > 0 || Number(a.quantity || 0) > 0));
const selected = computed(() => assets.value.find((a) => a.id === selectedId.value) || null);
const sum = computed(() => totals(held.value));
const stale = computed(() => held.value.filter((a) => needsUpdate(a)));
const split = computed(() => {
    const n = netWorth.value;
    if (!n) return [];
    return [
        { label: "Dompet", value: n.cash_total },
        { label: "Aset", value: n.investment_total },
        { label: "Piutang", value: n.receivable_total, to: "/patungan" },
        { label: "Utang", value: n.liabilities_total, negative: true },
    ];
});

async function load() {
    loadError.value = false;
    try {
        const [list, worth, prices] = await Promise.all([
            api.get("/api/assets"),
            api.get("/api/reports/net-worth").catch(() => null),
            api.get("/api/market-prices").catch(() => null),
        ]);
        assets.value = list.data.data;
        netWorth.value = worth?.data?.data ?? null;
        market.value = prices?.data?.data ?? {};
    } catch {
        loadError.value = true;
    } finally {
        loading.value = false;
    }
}

function open(asset) {
    selectedId.value = asset.id;
}

function onSaved(asset) {
    adding.value = false;
    load().then(() => (selectedId.value = asset.id));
    accountStore.fetchAccounts();
}

function onChanged() {
    load();
    accountStore.fetchAccounts();
}

function onDeleted() {
    selectedId.value = null;
    onChanged();
}

onMounted(() => {
    load();
    if (!accounts.value.length) accountStore.fetchAccounts();
    if (route.query.tambah) {
        adding.value = true;
        router.replace({ query: {} });
    }
});
</script>

<template>
    <div class="app-page assets-page">
        <PageHeader title="Aset" subtitle="Semua yang kamu punya, di satu tempat.">
            <button type="button" class="btn btn-primary" @click="adding = true"><Plus aria-hidden="true" />Tambah</button>
        </PageHeader>

        <section class="wallet-card assets-hero" aria-label="Kekayaan bersih">
            <div class="wallet-card-top"><span>Kekayaan bersih</span></div>
            <div v-if="!netWorth && loading" class="skeleton-block skeleton-line" style="width: 60%; height: 34px" />
            <div v-else class="wallet-card-value assets-hero-value">{{ formatRupiah(netWorth?.net_worth ?? sum.value, 0) }}</div>
            <dl v-if="split.length" class="assets-split">
                <div v-for="part in split" :key="part.label">
                    <dt>{{ part.label }}</dt>
                    <dd class="money">{{ part.negative && Number(part.value) > 0 ? compactRupiah(-Number(part.value)) : compactRupiah(part.value) }}</dd>
                </div>
            </dl>
            <p v-if="sum.counted" class="wallet-card-note assets-hero-note">
                <component :is="Number(sum.profit) >= 0 ? TrendingUp : TrendingDown" aria-hidden="true" class="inline h-4 w-4" />
                {{ Number(sum.profit) >= 0 ? "+" : "" }}{{ formatRupiah(sum.profit, 0) }} ({{ sum.percent }}%) dari modal
            </p>
        </section>

        <p v-if="loadError" role="alert" class="notice notice-neg">Daftar aset belum kebuka. <button type="button" class="link" @click="load">Coba lagi</button></p>

        <section class="card card-lg" :aria-busy="loading">
            <header class="card-head">
                <h2 class="card-title">Daftar aset</h2>
                <span v-if="held.length" class="card-sub">Untung/rugi</span>
            </header>
            <div v-if="loading && !assets.length" role="status" aria-label="Memuat">
                <div v-for="i in 3" :key="i" class="skeleton-row"><i class="skeleton-block skeleton-dot" /><span class="skeleton-copy"><i class="skeleton-block skeleton-line" style="width: 40%" /></span><i class="skeleton-block skeleton-line" style="width: 70px" /></div>
            </div>
            <EmptyState v-else-if="!held.length" art="chart" title="Belum ada aset" text="Punya emas, reksa dana pasar uang, atau deposito? Catat yang udah kamu punya, saldo dompet gak bakal kepotong.">
                <button type="button" class="btn btn-primary btn-sm" @click="adding = true"><Plus aria-hidden="true" />Tambah aset</button>
            </EmptyState>
            <ul v-else class="list stagger">
                <li v-for="asset in held" :key="asset.id">
                    <button type="button" class="list-row asset-row" @click="open(asset)">
                        <span class="asset-badge" :data-kind="kindOf(asset)" aria-hidden="true">{{ kindMeta(asset).short }}</span>
                        <span class="list-row-main">
                            <span class="list-row-title">{{ asset.name }}</span>
                            <span class="text-xs text-muted">{{ subtitle(asset) }}</span>
                        </span>
                        <span class="asset-row-amount">
                            <b class="money">{{ formatRupiah(currentValue(asset), 0) }}</b>
                            <small v-if="profitOf(asset)" class="money" :class="Number(profitOf(asset).amount) >= 0 ? 'text-pos' : 'text-neg'">{{ Number(profitOf(asset).amount) >= 0 ? "+" : "" }}{{ formatRupiah(profitOf(asset).amount, 0) }}</small>
                            <small v-else class="text-muted">mulai dicatat</small>
                        </span>
                    </button>
                </li>
            </ul>
        </section>

        <button v-for="asset in stale.slice(0, 1)" :key="asset.id" type="button" class="notice assets-reminder" @click="open(asset)">
            <AlertCircle aria-hidden="true" class="h-4 w-4 flex-none" />
            <span>Nilai <b>{{ asset.name }}</b> udah sebulan belum dikoreksi. Buka aplikasinya, lalu isi nilai sekarang.</span>
            <ChevronRight aria-hidden="true" class="h-4 w-4 flex-none" />
        </button>

        <router-link to="/aset/lanjutan" class="assets-advanced link text-sm">Mode lanjutan: riwayat beli/jual lengkap, unit RDPU, alokasi ke target</router-link>

        <AddAssetSheet :open="adding" :wallets="wallets" :market="market" @close="adding = false" @saved="onSaved" />
        <AssetDetailSheet :asset="selected" :wallets="wallets" :market="market" @close="selectedId = null" @changed="onChanged" @deleted="onDeleted" />
    </div>
</template>

<style scoped>
.assets-hero { gap: 14px; min-height: 0; }
.assets-hero-value { font-size: 34px; }
.assets-split { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; margin: 0; }
.assets-split div { display: grid; gap: 2px; padding: 8px 10px; border-radius: 14px; background: rgba(255, 255, 255, 0.08); }
.assets-split dt { font-size: 11px; color: var(--wallet-sub, #cfe9e0); }
.assets-split dd { margin: 0; font-size: 13px; font-weight: 600; white-space: nowrap; }
.assets-hero-note { margin: 0; color: #c4f25a; }
.asset-row { width: 100%; border: 0; background: none; color: inherit; text-align: left; cursor: pointer; gap: 12px; }
.asset-badge { display: grid; place-items: center; width: 40px; height: 40px; flex: none; border-radius: 14px; font-size: 13px; font-weight: 700; background: rgba(232, 185, 74, 0.16); color: #e8b94a; }
.asset-badge[data-kind="rdpu"] { background: rgba(110, 180, 255, 0.16); color: #7cb8ff; }
.asset-badge[data-kind="deposit"] { background: var(--pos-soft); color: var(--pos); }
.asset-row-amount { display: grid; justify-items: end; gap: 2px; font-size: 14px; }
.asset-row-amount small { font-size: 12px; }
.assets-reminder { display: flex; align-items: center; gap: 10px; width: 100%; text-align: left; cursor: pointer; }
.assets-advanced { display: block; text-align: center; }
@media (max-width: 420px) {
    .assets-split { grid-template-columns: repeat(2, minmax(0, 1fr)); }
}
</style>
