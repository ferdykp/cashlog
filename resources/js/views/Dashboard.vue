<!-- resources/js/views/Dashboard.vue -->
<script setup>
import { computed, defineAsyncComponent, inject, nextTick, onMounted, onUnmounted, ref } from "vue";
import { useRouter } from "vue-router";
import { storeToRefs } from "pinia";
import { Check, ChevronLeft, ChevronRight, Eye, EyeOff, LoaderCircle, Mail, Menu, Plus } from "@lucide/vue";
import api from "@/lib/axios";
import { localMonth } from "@/utils/dates";
import { compareDecimal, subtractDecimal } from "@/utils/decimal";
import { formatCompact, formatRupiah, firstName, greeting } from "@/utils/formatters";
import { accountTypeLabel, categoryStyle, creditAvailable, initials, shortDate, walletStyle } from "@/lib/ui";
import { useTheme } from "@/composables/useTheme";
import { useAccountStore } from "@/stores/account";
import { useAuthStore } from "@/stores/auth";
import { useBudgetStore } from "@/stores/budget";
import { useNotificationStore } from "@/stores/notification";
import AnimatedMoney from "@/components/AnimatedMoney.vue";
import OnboardingChecklist from "@/components/OnboardingChecklist.vue";
import TransactionComposer from "@/components/TransactionComposer.vue";
import ChatInput from "@/components/ui/ChatInput.vue";
import EmptyState from "@/components/ui/EmptyState.vue";
import WalletCard from "@/components/ui/WalletCard.vue";
const VueApexCharts = defineAsyncComponent(() => import("@/lib/charts"));

const router = useRouter();
const openMenu = inject("openMenu", () => {});
const accountStore = useAccountStore();
const authStore = useAuthStore();
const budgetStore = useBudgetStore();
const notify = useNotificationStore();
const { accounts } = storeToRefs(accountStore);
const { budgets, isLoading: loadingBudgets, totalBudgetLimit, totalBudgetSpent, totalBudgetPercentage } = storeToRefs(budgetStore);
const { isDark } = useTheme();

const name = computed(() => firstName(authStore.user?.name));
const today = new Date();
const dateLine = today.toLocaleDateString("id-ID", { weekday: "long", day: "numeric", month: "long" });
const monthName = today.toLocaleDateString("id-ID", { month: "long" });
const daysLeft = new Date(today.getFullYear(), today.getMonth() + 1, 0).getDate() - today.getDate();

/* ── Privacy toggle ── */
const visible = ref(localStorage.getItem("ledger:balance-visible") !== "false");
function toggleVisible() {
    visible.value = !visible.value;
    localStorage.setItem("ledger:balance-visible", String(visible.value));
}
const masked = computed(() => !visible.value);
function money(value) {
    return visible.value ? formatRupiah(value) : "Rp ••••••";
}

/* ── Net worth ── */
const netWorth = ref(null);
const netWorthValue = computed(() => netWorth.value?.net_worth ?? netWorth.value?.total_assets ?? "0.00");
const investmentTotal = computed(() => netWorth.value?.investment_total || "0.00");
const liabilities = computed(() => netWorth.value?.liabilities_total || "0.00");
const netParts = computed(() => {
    const parts = [
        { key: "Siap pakai", value: netWorth.value?.cash_total || "0.00" },
        { key: "Investasi", value: investmentTotal.value },
    ];
    if (compareDecimal(liabilities.value, "0.00") > 0) parts.push({ key: "Utang kartu", value: `-${liabilities.value}`, neg: true });
    return parts;
});

/* ── Wallet carousel ── */
const walletAccounts = computed(() => accounts.value.filter((account) => !account.is_archived && ["cash", "bank", "ewallet", "credit_card"].includes(account.type)));
const wallets = computed(() => {
    const seen = {};
    const cards = walletAccounts.value.map((account) => {
        seen[account.type] = (seen[account.type] ?? -1) + 1;
        const credit = creditAvailable(account);
        const isCard = account.type === "credit_card";
        return {
            key: `a${account.id}`,
            type: account.type,
            typeLabel: isCard ? "Kartu kredit" : account.purpose === "savings" ? `${accountTypeLabel(account.type)} · tabungan` : accountTypeLabel(account.type),
            name: isCard && credit !== null ? `Sisa limit ${account.name}` : account.name,
            value: isCard ? (credit ?? account.credit_used ?? "0") : account.balance || "0",
            note: isCard
                ? compareDecimal(account.credit_used || "0", "0.00") > 0
                    ? `Utang ${money(account.credit_used)}`
                    : "Belum ada utang, mantap"
                : account.purpose === "savings"
                  ? "Uang tabungan, jangan dipakai jajan"
                  : "Siap dipakai",
            style: walletStyle(account.type, seen[account.type]),
        };
    });
    if (compareDecimal(investmentTotal.value, "0.00") > 0)
        cards.push({ key: "inv", type: "investment", typeLabel: "Investasi", name: "Semua investasimu", value: investmentTotal.value, note: "Emas, reksa dana, dan lainnya", style: walletStyle("investment") });
    return cards;
});
const scroller = ref(null);
const activeWallet = ref(0);
function onWalletScroll() {
    const el = scroller.value;
    if (!el?.firstElementChild) return;
    const step = el.firstElementChild.getBoundingClientRect().width + 12;
    activeWallet.value = Math.max(0, Math.min(wallets.value.length - 1, Math.round(el.scrollLeft / step)));
}
function scrollWallets(direction) {
    const el = scroller.value;
    if (!el?.firstElementChild) return;
    const step = el.firstElementChild.getBoundingClientRect().width + 12;
    el.scrollBy({ left: direction * step, behavior: "smooth" });
}
function goToWallet(index) {
    const el = scroller.value;
    if (!el?.children[index]) return;
    el.scrollTo({ left: el.children[index].offsetLeft - el.firstElementChild.offsetLeft, behavior: "smooth" });
}

/* ── This month ── */
const month = ref({ income: "0.00", expense: "0.00", categories: [] });
const savings = computed(() => subtractDecimal(month.value.income || "0", month.value.expense || "0"));
const savingsPositive = computed(() => compareDecimal(savings.value, "0.00") >= 0);
const budgetLeft = computed(() => {
    const left = subtractDecimal(totalBudgetLimit.value, totalBudgetSpent.value);
    return compareDecimal(left, "0.00") > 0 ? left : "0.00";
});
const budgetRows = computed(() =>
    [...budgets.value]
        .sort((a, b) => Number(b.percentage || 0) - Number(a.percentage || 0))
        .slice(0, 4)
        .map((budget) => ({
            id: budget.id,
            name: budget.category?.name || "Kategori",
            color: budget.category?.color,
            left: budget.remaining_amount,
            percent: Math.min(100, Number(budget.percentage || 0)),
            state: Number(budget.percentage || 0) >= 100 ? "is-over" : Number(budget.percentage || 0) >= 80 ? "is-warn" : "",
        })),
);

/* ── Cash flow chart ── */
const flow = ref([]);
const loadingFlow = ref(true);
const hasFlow = computed(() => flow.value.some((row) => Number(row.income) > 0 || Number(row.expense) > 0));
const chartSeries = computed(() => [
    { name: "Masuk", type: "line", data: flow.value.map((row) => Number(row.income || 0)) },
    { name: "Keluar", type: "area", data: flow.value.map((row) => Number(row.expense || 0)) },
]);
const chartOptions = computed(() => {
    const ink = isDark.value ? "#F3F5F7" : "#0B0F0C";
    const lime = isDark.value ? "#C4F25A" : "#5E9A00";
    const muted = isDark.value ? "#98A1AE" : "#59625B";
    return {
        chart: { type: "line", toolbar: { show: false }, zoom: { enabled: false }, fontFamily: "Inter, sans-serif", parentHeightOffset: 0, animations: { speed: 500 } },
        colors: [ink, lime],
        stroke: { curve: "smooth", width: [2, 2.5], dashArray: [5, 0] },
        fill: { type: ["solid", "gradient"], gradient: { shadeIntensity: 0, opacityFrom: 0.35, opacityTo: 0, stops: [0, 100] } },
        markers: { size: 0, hover: { size: 5 } },
        dataLabels: { enabled: false },
        legend: { show: false },
        grid: { borderColor: isDark.value ? "#1F242C" : "#ECEFEA", strokeDashArray: 0, padding: { left: 4, right: 4 } },
        xaxis: { categories: flow.value.map((row) => row.label), labels: { style: { colors: muted, fontSize: "12px" } }, axisBorder: { show: false }, axisTicks: { show: false } },
        yaxis: { labels: { style: { colors: muted, fontSize: "11px" }, formatter: (value) => formatCompact(value).replace("Rp ", "") } },
        tooltip: { theme: isDark.value ? "dark" : "light", y: { formatter: (value) => (visible.value ? formatRupiah(value) : "Rp ••••••") } },
    };
});

/* ── Recent + goals ── */
const recent = ref([]);
const loadingRecent = ref(true);
const goal = ref(null);
const loadingGoal = ref(true);
function txTitle(tx) {
    if (tx.type === "transfer") return tx.note || `Pindah ke ${tx.related_account?.name || "dompet lain"}`;
    return tx.note || tx.category?.name || (tx.type === "income" ? "Pemasukan" : "Pengeluaran");
}
function txMeta(tx) {
    return [tx.type === "transfer" ? "Pindah dompet" : tx.category?.name || "Tanpa kategori", tx.account?.name, shortDate(tx.date)].filter(Boolean).join(" · ");
}
function txAmount(tx) {
    if (!visible.value) return "Rp ••••••";
    const sign = tx.type === "income" ? "+" : tx.type === "expense" ? "−" : "";
    return `${sign}${formatRupiah(tx.amount || "0")}`;
}

/* ── Email review ── */
const email = ref(null);
const emailItems = computed(() => email.value?.pending_preview || []);
const emailCount = computed(() => Number(email.value?.pending_count || 0));
const confirmingId = ref(null);
let emailTimer = null;
function bankLabel(code) {
    return { bca: "BCA", blu: "blu", mandiri: "Mandiri", seabank: "SeaBank" }[String(code || "").toLowerCase()] || "Bank";
}
async function refreshEmail() {
    if (document.visibilityState !== "visible") return;
    try {
        const { data } = await api.get("/api/integrations/email");
        email.value = data?.data || null;
        const connected = (email.value?.connections || []).some((c) => c.status === "connected");
        if (!connected && emailTimer) {
            window.clearInterval(emailTimer);
            emailTimer = null;
        }
    } catch {
        /* the home page stays usable without it */
    }
}
async function confirmEmail(item) {
    if (!item.quick_confirmable || confirmingId.value) return;
    confirmingId.value = item.id;
    try {
        await api.post(`/api/integrations/email/imports/${item.id}/confirm`, {
            account_id: Number(item.account_id),
            related_account_id: item.related_account_id ? Number(item.related_account_id) : null,
            direction: item.type === "transfer" ? item.direction : null,
            type: item.type,
            amount: item.amount,
            date: item.date,
            note: item.note || "Transaksi dari Gmail",
        });
        notify.notify({ message: "Transaksi dari email sudah dicatat.", type: "success" });
        window.dispatchEvent(new Event("ledger:data-changed"));
        await refreshEmail();
    } catch (error) {
        notify.notify({ message: error.response?.data?.message || "Belum bisa dicatat. Cek dulu di halaman email ya.", type: "error" });
    } finally {
        confirmingId.value = null;
    }
}

/* ── Loading ── */
let refreshing = false;
let again = false;
async function refresh() {
    if (refreshing) {
        again = true;
        return;
    }
    refreshing = true;
    try {
        await Promise.all([
            accountStore.fetchAccounts(),
            budgetStore.fetchBudgets(localMonth()),
            api.get("/api/reports/net-worth").then(({ data }) => (netWorth.value = data.data)).catch(() => {}),
            api.get("/api/reports/dashboard-summary", { params: { month: localMonth() } }).then(({ data }) => (month.value = data.data)).catch(() => {}),
            api
                .get("/api/transactions", { params: { limit: 5 } })
                .then(({ data }) => (recent.value = data.data || []))
                .catch(() => {})
                .finally(() => (loadingRecent.value = false)),
            api
                .get("/api/goals/funding-summary")
                .then(({ data }) => (goal.value = (data.data || [])[0] || null))
                .catch(() => {})
                .finally(() => (loadingGoal.value = false)),
            api
                .get("/api/reports/cash-flow", { params: { months: 6 } })
                .then(({ data }) => (flow.value = data.data || []))
                .catch(() => {})
                .finally(() => (loadingFlow.value = false)),
        ]);
    } finally {
        refreshing = false;
        if (again) {
            again = false;
            void refresh();
        }
        await nextTick();
        onWalletScroll();
    }
}
const goalPercent = computed(() => Math.min(100, Number(goal.value?.savings_progress_percent || 0)));
const goalLeft = computed(() => {
    if (!goal.value) return "0.00";
    const left = subtractDecimal(goal.value.target_amount || "0", goal.value.current_amount || "0");
    return compareDecimal(left, "0.00") > 0 ? left : "0.00";
});
const totalAccountsLabel = computed(() => {
    const count = walletAccounts.value.filter((a) => a.type !== "credit_card").length;
    const bits = [`${count} dompet`];
    if (compareDecimal(investmentTotal.value, "0.00") > 0) bits.push("investasi");
    let text = bits.join(" + ");
    if (compareDecimal(liabilities.value, "0.00") > 0) text += ", sudah dipotong utang kartu";
    return text;
});

/* ── The desktop composer panel only exists on wide screens ── */
const wideQuery = window.matchMedia("(min-width: 1280px)");
const wide = ref(wideQuery.matches);
const onWide = (event) => (wide.value = event.matches);
wideQuery.addEventListener?.("change", onWide);
onUnmounted(() => wideQuery.removeEventListener?.("change", onWide));

/* ── Chat line on the home page opens the composer with the sentence ── */
const chat = ref("");
function sendChat(text) {
    router.push({ path: "/transactions/create", query: { q: text } });
}

onMounted(() => {
    void refresh();
    void refreshEmail();
    emailTimer = window.setInterval(refreshEmail, 60000);
    window.addEventListener("ledger:data-changed", refresh);
});
onUnmounted(() => {
    window.clearInterval(emailTimer);
    window.removeEventListener("ledger:data-changed", refresh);
});
</script>

<template>
    <div class="app-page home cashlog-home">
        <div class="home-layout">
            <div class="home-main">
                <!-- Greeting -->
                <header class="home-head">
                    <div class="home-hello">
                        <span class="avatar lg:hidden" aria-hidden="true">{{ name.charAt(0).toUpperCase() }}</span>
                        <div class="min-w-0">
                            <span class="home-sub lg:hidden">{{ greeting() }}</span>
                            <span class="home-sub hidden lg:block">{{ dateLine }}. Semoga harimu lancar!</span>
                            <h1>Hai, {{ name }}!</h1>
                        </div>
                    </div>
                    <div class="home-head-actions">
                        <ChatInput v-model="chat" class="hidden lg:flex home-head-chat" @submit="sendChat" />
                        <button type="button" class="icon-btn" :aria-label="visible ? 'Sembunyikan nominal' : 'Tampilkan nominal'" :aria-pressed="!visible" @click="toggleVisible">
                            <Eye v-if="visible" aria-hidden="true" /><EyeOff v-else aria-hidden="true" />
                        </button>
                        <button type="button" class="icon-btn lg:hidden" aria-label="Buka semua menu" @click="openMenu"><Menu aria-hidden="true" /></button>
                    </div>
                </header>

                <!-- Total + wallets -->
                <section class="home-hero" aria-label="Hartamu">
                    <div class="home-total">
                        <div class="flex items-center justify-between gap-2">
                            <span class="home-sub">Total hartamu</span>
                            <span v-if="netWorth" class="badge" :class="savingsPositive ? 'badge-accent' : 'badge-neg'">
                                {{ savingsPositive ? "+" : "−" }}{{ visible ? formatCompact(savings.replace("-", "")) : "Rp •••" }} bulan ini
                            </span>
                        </div>
                        <div v-if="!netWorth" class="skeleton-block skeleton-line mt-2" style="width: 70%; height: 38px" />
                        <strong v-else class="home-total-value"><AnimatedMoney :value="netWorthValue" :masked="masked" /></strong>
                        <span class="home-sub lg:hidden">{{ totalAccountsLabel }}</span>
                        <dl class="home-total-parts hidden lg:flex">
                            <div v-for="part in netParts" :key="part.key">
                                <dt>{{ part.key }}</dt>
                                <dd class="money" :class="{ 'money-neg': part.neg }">{{ part.neg ? "−" + money(part.value.replace("-", "")) : money(part.value) }}</dd>
                            </div>
                        </dl>
                    </div>

                    <div class="home-wallets">
                        <div class="home-wallets-head hidden lg:flex">
                            <h2 class="card-title">Dompet kamu <span class="home-sub font-body">geser buat lihat semua</span></h2>
                            <div v-if="wallets.length > 1" class="flex gap-1.5">
                                <button type="button" class="icon-btn is-sm" aria-label="Dompet sebelumnya" @click="scrollWallets(-1)"><ChevronLeft aria-hidden="true" /></button>
                                <button type="button" class="icon-btn is-sm is-accent" aria-label="Dompet berikutnya" @click="scrollWallets(1)"><ChevronRight aria-hidden="true" /></button>
                            </div>
                        </div>
                        <div v-if="accountStore.isLoading && !wallets.length" class="wallet-scroller" aria-hidden="true">
                            <div class="wallet-slide skeleton-block" style="border-radius: 26px" />
                            <div class="wallet-slide skeleton-block" style="border-radius: 26px" />
                        </div>
                        <div v-else-if="!wallets.length" class="wallet-empty">
                            <b>Belum ada dompet</b>
                            <span>Tambah rekening, e-wallet, atau uang tunai biar saldonya kelihatan di sini.</span>
                            <router-link to="/accounts" class="btn btn-primary btn-sm"><Plus aria-hidden="true" />Tambah dompet</router-link>
                        </div>
                        <template v-else>
                            <div
                                ref="scroller"
                                class="wallet-scroller"
                                tabindex="0"
                                role="region"
                                aria-roledescription="carousel"
                                aria-label="Kartu dompet. Geser atau pakai tombol panah."
                                @scroll.passive="onWalletScroll"
                            >
                                <WalletCard
                                    v-for="(wallet, index) in wallets"
                                    :key="wallet.key"
                                    class="wallet-slide"
                                    :type="wallet.type"
                                    :type-label="wallet.typeLabel"
                                    :name="wallet.name"
                                    :value="wallet.value"
                                    :note="wallet.note"
                                    :position="`${index + 1}/${wallets.length}`"
                                    :masked="masked"
                                    :wallet-style="wallet.style"
                                    :aria-label="`${index + 1} dari ${wallets.length}: ${wallet.name}`"
                                />
                            </div>
                            <div v-if="wallets.length > 1" class="wallet-dots" role="tablist" aria-label="Pilih dompet">
                                <button
                                    v-for="(wallet, index) in wallets"
                                    :key="wallet.key"
                                    type="button"
                                    role="tab"
                                    :aria-selected="index === activeWallet"
                                    :aria-label="wallet.name"
                                    @click="goToWallet(index)"
                                />
                            </div>
                        </template>
                    </div>
                </section>

                <ChatInput v-model="chat" class="lg:hidden" @submit="sendChat" />

                <OnboardingChecklist />

                <!-- Email review -->
                <section v-if="(email?.connections || []).length && emailCount > 0" class="card home-email" aria-labelledby="email-review-title">
                    <div class="card-head">
                        <h2 id="email-review-title" class="card-title flex items-center gap-2"><Mail class="h-4 w-4 text-accent-ink" aria-hidden="true" />Dari email bank</h2>
                        <span class="badge badge-accent" role="status">{{ emailCount }} nunggu dicek</span>
                    </div>
                    <ul class="list">
                        <li v-for="item in emailItems" :key="item.id" class="list-row">
                            <span class="cat-badge is-sm" :style="categoryStyle('#536F83')"><Mail aria-hidden="true" /></span>
                            <span class="list-row-main">
                                <span class="list-row-title">{{ item.counterparty_name || bankLabel(item.bank_code) }}</span>
                                <span class="list-row-meta">{{ bankLabel(item.bank_code) }}<template v-if="item.account_name"> · {{ item.account_name }}</template><template v-if="item.date"> · {{ shortDate(item.date) }}</template></span>
                            </span>
                            <span class="list-row-amount">{{ item.amount ? money(item.amount) : "—" }}</span>
                            <button
                                v-if="item.quick_confirmable"
                                type="button"
                                class="btn btn-secondary btn-sm"
                                :disabled="confirmingId !== null"
                                :aria-label="`Catat transaksi dari ${item.counterparty_name || bankLabel(item.bank_code)}`"
                                @click="confirmEmail(item)"
                            >
                                <LoaderCircle v-if="confirmingId === item.id" class="animate-spin" aria-hidden="true" /><Check v-else aria-hidden="true" />Catat
                            </button>
                        </li>
                    </ul>
                    <router-link to="/settings/email" class="link mt-2">Cek semuanya <ChevronRight aria-hidden="true" /></router-link>
                </section>

                <div class="home-grid">
                    <!-- This month + chart -->
                    <section class="card card-lg home-month" aria-labelledby="month-title">
                        <div class="card-head">
                            <div>
                                <h2 id="month-title" class="card-title">{{ monthName }} kamu</h2>
                                <p class="card-sub hidden lg:block">
                                    {{ monthName }} ini kamu {{ savingsPositive ? "hemat" : "tekor" }}
                                    <b :class="savingsPositive ? 'text-pos' : 'text-neg'">{{ savingsPositive ? "+" : "−" }}{{ money(savings.replace("-", "")) }}</b>
                                </p>
                            </div>
                            <span class="card-sub">tinggal {{ daysLeft }} hari lagi</span>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div class="stat"><span class="stat-label">Uang masuk</span><b class="stat-value text-pos"><AnimatedMoney :value="month.income" :masked="masked" /></b></div>
                            <div class="stat"><span class="stat-label">Uang keluar</span><b class="stat-value"><AnimatedMoney :value="month.expense" :masked="masked" /></b></div>
                        </div>
                        <p v-if="budgets.length" class="card-sub mt-3">
                            Jatah belanja masih <b class="text-ink">{{ money(budgetLeft) }}</b>{{ totalBudgetPercentage < 80 ? ", aman kok" : totalBudgetPercentage < 100 ? ", mulai mepet nih" : ", udah kelewat" }}
                        </p>
                        <div class="home-chart">
                            <div class="home-chart-legend" aria-hidden="true"><span><i class="is-in" />Masuk</span><span><i class="is-out" />Keluar</span></div>
                            <div v-if="loadingFlow" class="home-chart-skeleton" role="status" aria-label="Memuat arus kas"><i v-for="i in 6" :key="i" class="skeleton-block" :style="{ height: `${30 + i * 9}%` }" /></div>
                            <VueApexCharts v-else-if="hasFlow" type="line" height="190" :options="chartOptions" :series="chartSeries" />
                            <p v-else class="home-chart-empty">Grafiknya muncul setelah kamu catat beberapa transaksi.</p>
                            <ul v-if="hasFlow" class="sr-only" aria-label="Arus kas per bulan">
                                <li v-for="row in flow" :key="row.month">{{ row.label }}: masuk {{ money(row.income) }}, keluar {{ money(row.expense) }}</li>
                            </ul>
                        </div>
                    </section>

                    <!-- Budgets -->
                    <section class="card card-lg home-budgets" aria-labelledby="budget-title">
                        <div class="card-head">
                            <h2 id="budget-title" class="card-title">Jatah belanja</h2>
                            <span v-if="budgets.length" class="card-sub">baru kepakai {{ Math.round(totalBudgetPercentage) }}%</span>
                        </div>
                        <div v-if="loadingBudgets" class="flex flex-col gap-4"><i v-for="i in 3" :key="i" class="skeleton-block skeleton-line" style="height: 26px" /></div>
                        <EmptyState v-else-if="!budgetRows.length" compact title="Belum ada jatah belanja" text="Kasih batas per kategori biar tahu kapan harus ngerem.">
                            <router-link to="/budget" class="btn btn-secondary btn-sm">Atur jatah</router-link>
                        </EmptyState>
                        <ul v-else class="flex flex-col gap-4">
                            <li v-for="row in budgetRows" :key="row.id" class="cat-tone" :style="categoryStyle(row.color)">
                                <div class="mb-1.5 flex justify-between gap-2 text-[13px]">
                                    <span class="flex min-w-0 items-center gap-2"><i class="dot" aria-hidden="true" /><span class="truncate">{{ row.name }}</span></span>
                                    <span class="shrink-0 text-muted">{{ compareDecimal(row.left, "0.00") > 0 ? `sisa ${money(row.left)}` : "habis" }}</span>
                                </div>
                                <div class="meter" :class="row.state" role="progressbar" :aria-valuenow="row.percent" aria-valuemin="0" aria-valuemax="100" :aria-label="`${row.name} terpakai ${row.percent}%`">
                                    <i :style="{ transform: `scaleX(${row.percent / 100})` }" />
                                </div>
                            </li>
                        </ul>
                        <router-link v-if="budgetRows.length" to="/budget" class="link mt-auto pt-3">Lihat semua jatah <ChevronRight aria-hidden="true" /></router-link>
                    </section>
                </div>

                <!-- Recent -->
                <section class="card card-lg home-recent" aria-labelledby="recent-title">
                    <div class="card-head mb-1">
                        <h2 id="recent-title" class="card-title">Barusan</h2>
                        <router-link to="/transactions" class="link">Lihat semua</router-link>
                    </div>
                    <div v-if="loadingRecent" role="status" aria-label="Memuat transaksi">
                        <div v-for="i in 3" :key="i" class="skeleton-row">
                            <i class="skeleton-block skeleton-dot" /><span class="skeleton-copy"><i class="skeleton-block skeleton-line" style="width: 55%" /><i class="skeleton-block skeleton-line" style="width: 35%; height: 8px" /></span>
                        </div>
                    </div>
                    <EmptyState v-else-if="!recent.length" compact title="Belum ada catatan" text="Mulai dari yang kecil, kopi pagi juga dihitung.">
                        <router-link to="/transactions/create" class="btn btn-primary btn-sm"><Plus aria-hidden="true" />Catat yang pertama</router-link>
                    </EmptyState>
                    <ul v-else class="list stagger">
                        <li v-for="tx in recent" :key="tx.id">
                            <router-link :to="tx.is_locked ? '/transactions' : `/transactions/${tx.id}/edit`" class="list-row home-tx">
                                <span class="cat-badge" :style="categoryStyle(tx.type === 'transfer' ? '#536F83' : tx.category?.color)">{{ tx.type === "transfer" ? "⇄" : initials(tx.category?.name || txTitle(tx)) }}</span>
                                <span class="list-row-main">
                                    <span class="list-row-title">{{ txTitle(tx) }}</span>
                                    <span class="list-row-meta">{{ txMeta(tx) }}</span>
                                </span>
                                <span class="home-tx-cat hidden xl:block">{{ tx.type === "transfer" ? "Pindah dompet" : tx.category?.name || "—" }}</span>
                                <span class="home-tx-acc hidden xl:block">{{ tx.account?.name }}</span>
                                <span class="list-row-amount" :class="{ 'money-pos': tx.type === 'income' }">{{ txAmount(tx) }}</span>
                            </router-link>
                        </li>
                    </ul>
                </section>

                <!-- Goal + investments -->
                <div class="home-grid is-even">
                    <router-link to="/goals" class="card card-link home-goal">
                        <div class="card-head"><h2 class="card-title">Target utama</h2><ChevronRight class="h-4 w-4 text-muted" aria-hidden="true" /></div>
                        <i v-if="loadingGoal" class="skeleton-block skeleton-line" style="height: 40px" />
                        <template v-else-if="goal">
                            <b class="block truncate text-[15px]">{{ goal.name }}</b>
                            <span class="card-sub">{{ money(goal.current_amount) }} dari {{ money(goal.target_amount) }}</span>
                            <div class="meter is-lg mt-3" role="progressbar" :aria-valuenow="goalPercent" aria-valuemin="0" aria-valuemax="100" :aria-label="`${goalPercent}% tercapai`">
                                <i :style="{ transform: `scaleX(${goalPercent / 100})` }" />
                            </div>
                            <span class="card-sub mt-2 block">{{ goalPercent }}% tercapai · kurang {{ money(goalLeft) }}</span>
                        </template>
                        <span v-else class="card-sub">Mau nabung buat apa? Bikin target pertamamu.</span>
                    </router-link>
                    <router-link to="/investasi" class="card card-link home-invest">
                        <div class="card-head"><h2 class="card-title">Investasi</h2><ChevronRight class="h-4 w-4 text-muted" aria-hidden="true" /></div>
                        <b class="stat-value"><AnimatedMoney :value="investmentTotal" :masked="masked" /></b>
                        <span class="card-sub">
                            <template v-if="compareDecimal(netWorth?.investment_in_transit || '0', '0.00') > 0">{{ money(netWorth.investment_in_transit) }} masih diproses</template>
                            <template v-else>Emas, reksa dana, dan lainnya</template>
                        </span>
                    </router-link>
                </div>
            </div>

            <aside v-if="wide" class="home-aside" aria-label="Catat cepat">
                <TransactionComposer variant="panel" />
            </aside>
        </div>
    </div>
</template>
