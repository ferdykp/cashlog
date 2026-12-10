<!-- resources/js/views/TransactionHistory.vue -->
<script setup>
import { localDate, localMonth } from "@/utils/dates";
import { ref, onMounted, onUnmounted, computed, watch } from "vue";
import { useRouter } from "vue-router";
import { storeToRefs } from "pinia";
import { useAccountStore } from "@/stores/account";
import { useCategoryStore } from "@/stores/category";
import { formatRupiah } from "@/utils/formatters";
import {
    Plus,
    Search,
    ChevronDown,
    Utensils,
    Car,
    ShoppingBag,
    Building2,
    Tag,
    X,
    History,
    Trash2,
    Pencil,
    Copy,
    AlertTriangle,
    Loader2,
    ArrowLeftRight,
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    List,
    ExternalLink,
} from "@lucide/vue";
import api from "@/lib/axios";
import PageHeader from "@/components/ui/PageHeader.vue";
import EmptyState from "@/components/ui/EmptyState.vue";
import Sheet from "@/components/ui/Sheet.vue";
import { categoryStyle, initials } from "@/lib/ui";
import { previousMonth } from "@/utils/dates";
import { useNotificationStore } from "@/stores/notification";
import { addDecimal, compareDecimal, subtractDecimal } from "@/utils/decimal";

const router = useRouter();
const accountStore = useAccountStore();
const categoryStore = useCategoryStore();

const { accounts } = storeToRefs(accountStore);
const { categories } = storeToRefs(categoryStore);

const transactions = ref([]);
const page = ref(1),
    lastPage = ref(1);
let requestVersion = 0;
const notify = useNotificationStore();
const isLoading = ref(true);
const viewMode = ref("list");
const calendarMonth = ref(localMonth());
const selectedCalendarDate = ref(localDate());

// Filter & Search State
const searchQuery = ref("");
const selectedTime = ref("all");
const selectedCategory = ref("all");
const selectedAccount = ref("all");
const selectedType = ref("all");

// State Delete Modal
const isDeleteModalOpen = ref(false);
const transactionToDelete = ref(null);
const isDeleting = ref(false);

const iconMap = {
    makanan: Utensils,
    transportasi: Car,
    belanja: ShoppingBag,
    pendapatan: Building2,
};

function transactionLink(tx) {
    const purpose = tx.financial_purpose || "";
    if (purpose === "balance_adjustment") return "/accounts";
    if (purpose.startsWith("asset_")) return "/aset/lanjutan";
    if (purpose.startsWith("shared_")) return "/kolaborasi";
    if (purpose.startsWith("debt_")) return "/patungan";
    return `/transactions/${tx.id}/edit`;
}

const weekdays = ["Sen", "Sel", "Rab", "Kam", "Jum", "Sab", "Min"];
const hasFilters = computed(() => Boolean(searchQuery.value.trim()) || [selectedTime, selectedCategory, selectedAccount, selectedType].some((r) => r.value !== "all"));
function resetFilters() {
    searchQuery.value = "";
    selectedTime.value = "all";
    selectedCategory.value = "all";
    selectedAccount.value = "all";
    selectedType.value = "all";
}
function txTitle(tx) {
    return tx.note || (tx.type === "transfer" ? "Pindah dompet" : tx.category?.name || "Transaksi");
}
function txMeta(tx) {
    if (tx.type === "transfer") return `${tx.account?.name || "Dompet asal"} → ${tx.related_account?.name || "Dompet tujuan"}`;
    return `${tx.purpose_label || tx.category?.name || "Tanpa kategori"} · ${tx.account?.name || "Dompet"}`;
}
function txAmount(tx) {
    const sign = tx.type === "income" ? "+" : tx.type === "expense" ? "−" : "";
    return `${sign}${formatRupiah(tx.amount, 0)}`;
}
function txStyle(tx) {
    return categoryStyle(tx.type === "transfer" ? "#536F83" : tx.category?.color || (tx.type === "income" ? "#7FA83A" : "#8A8F98"));
}
function txBadge(tx) {
    return tx.type === "transfer" ? "⇄" : initials(tx.category?.name || txTitle(tx));
}
function amountClass(tx) {
    return { "money-pos": tx.type === "income", "text-info": tx.type === "transfer" };
}

function getCategoryIcon(categoryName) {
    if (!categoryName) return Tag;
    const key = categoryName.toLowerCase();
    for (const k in iconMap) {
        if (key.includes(k)) return iconMap[k];
    }
    return Tag;
}

onMounted(async () => {
    fetchTransactions();
    if (accounts.value.length === 0) accountStore.fetchAccounts();
    if (categories.value.length === 0) categoryStore.fetchCategories();
});

async function fetchTransactions(append = false) {
    const version = ++requestVersion;
    const requestedPage = append === true ? page.value + 1 : 1;
    isLoading.value = true;
    try {
        const calendarView = viewMode.value === "calendar";
        const params = { page: requestedPage, per_page: calendarView ? 100 : 50 };
        if (searchQuery.value.trim()) params.search = searchQuery.value.trim();
        if (selectedCategory.value !== "all")
            params.category_id = selectedCategory.value;
        if (selectedAccount.value !== "all")
            params.account_id = selectedAccount.value;
        if (selectedType.value !== "all") params.type = selectedType.value;
        if (calendarView) {
            params.month = calendarMonth.value;
        } else {
            if (selectedTime.value === "this_month") params.month = localMonth();
            if (selectedTime.value === "last_month") {
                params.month = previousMonth();
            }
        }
        const res = await api.get("/api/transactions", { params });
        if (version !== requestVersion) return;
        let data = res.data.data || [];
        let responseMeta = res.data.meta;
        if (calendarView) {
            for (let nextPage = 2; nextPage <= responseMeta.last_page; nextPage++) {
                const next = await api.get("/api/transactions", {
                    params: { ...params, page: nextPage },
                });
                if (version !== requestVersion) return;
                data = [...data, ...(next.data.data || [])];
                responseMeta = next.data.meta;
            }
        }
        transactions.value =
            append === true ? [...transactions.value, ...data] : data;
        page.value = responseMeta.current_page;
        lastPage.value = responseMeta.last_page;
    } catch (err) {
        console.warn("Gagal memuat riwayat transaksi:", err.message);
    } finally {
        if (version === requestVersion) isLoading.value = false;
    }
}

let filterTimer;
watch(
    [
        searchQuery,
        selectedTime,
        selectedCategory,
        selectedAccount,
        selectedType,
        viewMode,
        calendarMonth,
    ],
    () => {
        clearTimeout(filterTimer);
        filterTimer = setTimeout(fetchTransactions, 250);
    },
);

// Filtering Logic
const filteredTransactions = computed(() => transactions.value);
onUnmounted(() => {
    clearTimeout(filterTimer);
    requestVersion++;
});

// Group Transactions by Date
const groupedTransactions = computed(() => {
    const groups = {};

    filteredTransactions.value.forEach((tx) => {
        const dateKey = tx.date;
        if (!groups[dateKey]) {
            groups[dateKey] = {
                dateLabel: formatDateLabel(dateKey),
                transactions: [],
                dailyTotal: "0.00",
            };
        }

        groups[dateKey].transactions.push(tx);

        const amount = tx.amount || "0.00";
        if (tx.type === "income") {
            groups[dateKey].dailyTotal = addDecimal(
                groups[dateKey].dailyTotal,
                amount,
            );
        } else if (tx.type === "expense") {
            groups[dateKey].dailyTotal = subtractDecimal(
                groups[dateKey].dailyTotal,
                amount,
            );
        }
    });

    return Object.values(groups).sort(
        (a, b) =>
            new Date(b.transactions[0].date) - new Date(a.transactions[0].date),
    );
});

const calendarYear = computed(() => Number(calendarMonth.value.slice(0, 4)));
const calendarMonthIndex = computed(() => Number(calendarMonth.value.slice(5, 7)) - 1);
const calendarDays = computed(() => {
    const first = new Date(calendarYear.value, calendarMonthIndex.value, 1);
    const daysInMonth = new Date(calendarYear.value, calendarMonthIndex.value + 1, 0).getDate();
    const offset = (first.getDay() + 6) % 7;
    const cells = Array.from({ length: offset }, (_, index) => ({ key: `blank-${index}`, day: null }));
    for (let day = 1; day <= daysInMonth; day++) {
        const date = `${calendarMonth.value}-${String(day).padStart(2, "0")}`;
        const dayTransactions = transactions.value.filter((tx) => tx.date === date);
        const expense = dayTransactions
            .filter((tx) => tx.type === "expense" && !tx.financial_purpose)
            .reduce((total, tx) => addDecimal(total, tx.amount || "0"), "0");
        cells.push({
            key: date,
            day,
            date,
            expense,
            hasIncome: dayTransactions.some((tx) => tx.type === "income"),
            transactions: dayTransactions,
        });
    }
    while (cells.length % 7) cells.push({ key: `blank-${cells.length}`, day: null });
    return cells;
});

const calendarDayMap = computed(() => new Map(calendarDays.value.filter((cell) => cell.day).map((cell) => [cell.date, cell])));
const monthlyExpense = computed(() => calendarDays.value
    .filter((cell) => cell.day)
    .reduce((total, cell) => addDecimal(total, cell.expense || "0"), "0"));
const maxDailyExpense = computed(() => Math.max(0, ...calendarDays.value.map((cell) => Number(cell.expense || 0))));
const calendarScopeDays = computed(() => {
    const daysInMonth = new Date(calendarYear.value, calendarMonthIndex.value + 1, 0).getDate();
    const now = new Date();
    if (calendarYear.value === now.getFullYear() && calendarMonthIndex.value === now.getMonth()) return now.getDate();
    return calendarMonth.value < localMonth(now) ? daysInMonth : 0;
});
const daysWithoutExpenses = computed(() => {
    if (!calendarScopeDays.value) return 0;
    return calendarDays.value.filter((cell) => cell.day && cell.day <= calendarScopeDays.value && Number(cell.expense || 0) === 0).length;
});
const averageDailyExpense = computed(() => calendarScopeDays.value
    ? formatRupiah((Number(monthlyExpense.value) / calendarScopeDays.value).toFixed(0), 0)
    : formatRupiah(0, 0));
const selectedDay = computed(() => calendarDayMap.value.get(selectedCalendarDate.value));
const selectedDayTransactions = computed(() => selectedDay.value?.transactions || []);
const calendarMonthLabel = computed(() => new Date(calendarYear.value, calendarMonthIndex.value, 1)
    .toLocaleDateString("id-ID", { month: "long", year: "numeric" }));

function shiftCalendarMonth(amount) {
    const next = new Date(calendarYear.value, calendarMonthIndex.value + amount, 1);
    calendarMonth.value = localMonth(next);
    selectedCalendarDate.value = calendarMonth.value === localMonth()
        ? localDate()
        : `${calendarMonth.value}-01`;
}

function selectCalendarDate(date) {
    if (date) selectedCalendarDate.value = date;
}

function calendarCellStyle(cell) {
    if (!cell.day || !Number(cell.expense)) return {};
    const intensity = maxDailyExpense.value ? 10 + Math.sqrt(Number(cell.expense) / maxDailyExpense.value) * 26 : 10;
    return { "--calendar-spend-tint": `color-mix(in srgb, var(--negative) ${intensity}%, var(--surface))` };
}

function shortRupiah(amount) {
    const value = Number(amount || 0);
    if (value >= 1_000_000) return `${(value / 1_000_000).toLocaleString("id-ID", { maximumFractionDigits: 1 })} jt`;
    if (value >= 1_000) return `${Math.round(value / 1_000).toLocaleString("id-ID")} rb`;
    return value.toLocaleString("id-ID");
}

function formatCalendarDate(date) {
    return new Date(`${date}T00:00:00`).toLocaleDateString("id-ID", {
        weekday: "long", day: "numeric", month: "long",
    });
}

function formatDateLabel(dateStr) {
    const today = localDate();
    const yesterday = localDate(new Date(Date.now() - 86400000));

    const dateObj = new Date(dateStr);
    const formattedDate = dateObj.toLocaleDateString("id-ID", {
        day: "numeric",
        month: "short",
        year: "numeric",
    });

    if (dateStr === today) return `Hari ini, ${formattedDate}`;
    if (dateStr === yesterday) return `Kemarin, ${formattedDate}`;
    return formattedDate;
}

async function duplicateTransaction(tx) {
    if (isDeleting.value) return;
    isDeleting.value = true;
    try {
        await api.post("/api/transactions", {
            type: tx.type,
            amount: tx.amount,
            account_id: tx.account_id,
            to_account_id: tx.related_account_id || null,
            category_id: tx.category_id || null,
            date: localDate(),
            note: tx.note
                ? `${tx.note.slice(0, 490)} (salinan)`
                : "Salinan transaksi",
        });
        await fetchTransactions();
        await accountStore.fetchAccounts();
        window.dispatchEvent(new Event("ledger:data-changed"));
    } catch (err) {
        notify.notify({
            message: err.response?.data?.message || "Gagal menyalin transaksi.",
            type: "error",
        });
    } finally {
        isDeleting.value = false;
    }
}

function openDeleteModal(tx) {
    transactionToDelete.value = tx;
    isDeleteModalOpen.value = true;
}

function closeDeleteModal() {
    if (isDeleting.value) return;
    isDeleteModalOpen.value = false;
    transactionToDelete.value = null;
}

async function handleDelete() {
    if (!transactionToDelete.value || isDeleting.value) return;
    isDeleting.value = true;
    try {
        await api.delete(`/api/transactions/${transactionToDelete.value.id}`);
        window.dispatchEvent(new Event("ledger:data-changed"));

        // Hapus dari state lokal
        transactions.value = transactions.value.filter(
            (t) => t.id !== transactionToDelete.value.id,
        );

        // Update saldo dompet di store
        await accountStore.fetchAccounts();

        // Tutup modal
        isDeleteModalOpen.value = false;
        transactionToDelete.value = null;
    } catch (err) {
        notify.notify({
            message:
                err.response?.data?.message || "Gagal menghapus transaksi.",
            type: "error",
        });
    } finally {
        isDeleting.value = false;
    }
}
</script>

<template>
    <div class="app-page activity-page">
        <PageHeader title="Aktivitas" subtitle="Semua uang masuk dan keluar kamu, rapi per hari.">
            <div class="seg activity-switch" role="group" aria-label="Tampilan riwayat transaksi">
                <button type="button" class="seg-item" :aria-pressed="viewMode === 'list'" @click="viewMode = 'list'"><List aria-hidden="true" />Daftar</button>
                <button type="button" class="seg-item" :aria-pressed="viewMode === 'calendar'" @click="viewMode = 'calendar'"><CalendarDays aria-hidden="true" />Kalender</button>
            </div>
            <router-link to="/transactions/create" class="btn btn-primary hidden lg:inline-flex"><Plus aria-hidden="true" />Catat</router-link>
        </PageHeader>

        <div class="activity-filters">
            <label class="search-field">
                <Search aria-hidden="true" />
                <input v-model="searchQuery" type="search" placeholder="Cari catatan, kategori, dompet…" aria-label="Cari transaksi" />
                <button v-if="searchQuery" type="button" class="icon-btn is-sm" aria-label="Hapus pencarian" @click="searchQuery = ''"><X aria-hidden="true" /></button>
            </label>
            <div class="chip-scroll-rail activity-chip-rail no-scrollbar">
                <label v-if="viewMode === 'list'" class="select-chip" :class="{ 'is-set': selectedTime !== 'all' }">
                    <select v-model="selectedTime" aria-label="Filter waktu transaksi">
                        <option value="all">Semua waktu</option>
                        <option value="this_month">Bulan ini</option>
                        <option value="last_month">Bulan lalu</option>
                    </select>
                    <ChevronDown aria-hidden="true" />
                </label>
                <label class="select-chip" :class="{ 'is-set': selectedType !== 'all' }">
                    <select v-model="selectedType" aria-label="Filter jenis transaksi">
                        <option value="all">Semua jenis</option>
                        <option value="expense">Pengeluaran</option>
                        <option value="income">Pemasukan</option>
                        <option value="transfer">Pindah dompet</option>
                    </select>
                    <ChevronDown aria-hidden="true" />
                </label>
                <label class="select-chip" :class="{ 'is-set': selectedCategory !== 'all' }">
                    <select v-model="selectedCategory" aria-label="Filter kategori transaksi">
                        <option value="all">Semua kategori</option>
                        <option v-for="cat in categories" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                    </select>
                    <ChevronDown aria-hidden="true" />
                </label>
                <label class="select-chip" :class="{ 'is-set': selectedAccount !== 'all' }">
                    <select v-model="selectedAccount" aria-label="Filter rekening transaksi">
                        <option value="all">Semua dompet</option>
                        <option v-for="acc in accounts" :key="acc.id" :value="acc.id">{{ acc.name }}</option>
                    </select>
                    <ChevronDown aria-hidden="true" />
                </label>
            </div>
        </div>

        <section v-if="viewMode === 'calendar'" class="activity-calendar" aria-label="Kalender aktivitas transaksi">
            <div class="activity-calendar-toolbar">
                <button type="button" class="icon-btn" aria-label="Bulan sebelumnya" @click="shiftCalendarMonth(-1)"><ChevronLeft aria-hidden="true" /></button>
                <h2>{{ calendarMonthLabel }}</h2>
                <button type="button" class="icon-btn" aria-label="Bulan berikutnya" @click="shiftCalendarMonth(1)"><ChevronRight aria-hidden="true" /></button>
            </div>

            <div class="activity-calendar-stats" aria-label="Ringkasan pengeluaran bulanan">
                <div><span>Keluar bulan ini</span><i v-if="isLoading" class="skeleton-block skeleton-line" role="status" aria-label="Memuat ringkasan kalender" /><strong v-else class="money">{{ formatRupiah(monthlyExpense, 0) }}</strong></div>
                <div><span>Rata-rata / hari</span><i v-if="isLoading" class="skeleton-block skeleton-line" aria-hidden="true" /><strong v-else class="money">{{ averageDailyExpense }}</strong></div>
                <div><span>Hari tanpa jajan</span><i v-if="isLoading" class="skeleton-block skeleton-line" aria-hidden="true" /><strong v-else class="money">{{ daysWithoutExpenses }} / {{ calendarScopeDays }}</strong></div>
            </div>

            <div v-if="isLoading" class="activity-calendar-grid" role="status" aria-label="Memuat kalender transaksi">
                <div v-for="weekday in weekdays" :key="weekday" class="activity-calendar-weekday">{{ weekday }}</div>
                <i v-for="i in 35" :key="i" class="activity-calendar-skeleton skeleton-block" :style="{ opacity: String(0.45 + (i % 4) * 0.12) }" />
            </div>
            <div v-else class="activity-calendar-grid">
                <div v-for="weekday in weekdays" :key="weekday" class="activity-calendar-weekday">{{ weekday }}</div>
                <template v-for="cell in calendarDays" :key="cell.key">
                    <div v-if="!cell.day" class="activity-calendar-blank" aria-hidden="true"></div>
                    <button
                        v-else
                        type="button"
                        class="activity-calendar-day"
                        :class="{ 'is-selected': selectedCalendarDate === cell.date, 'is-today': cell.date === localDate() }"
                        :style="calendarCellStyle(cell)"
                        :aria-label="`${formatCalendarDate(cell.date)}${Number(cell.expense) ? `, pengeluaran ${formatRupiah(cell.expense, 0)}` : ', tanpa pengeluaran'}${cell.hasIncome ? ', ada pemasukan' : ''}`"
                        :aria-pressed="selectedCalendarDate === cell.date"
                        @click="selectCalendarDate(cell.date)"
                    >
                        <span class="activity-calendar-day-number">{{ cell.day }}</span>
                        <span v-if="cell.hasIncome" class="activity-calendar-income-dot" aria-hidden="true"></span>
                        <span v-if="Number(cell.expense)" class="activity-calendar-day-amount">{{ shortRupiah(cell.expense) }}</span>
                    </button>
                </template>
            </div>

            <div class="activity-calendar-legend">
                <span><i class="activity-calendar-heat-key" aria-hidden="true"></i>Makin pekat, makin banyak keluar</span>
                <span><i class="activity-calendar-income-dot" aria-hidden="true"></i>Ada uang masuk</span>
            </div>

            <div class="activity-calendar-detail">
                <div class="activity-calendar-detail-head">
                    <h3>{{ selectedCalendarDate ? formatCalendarDate(selectedCalendarDate) : "Pilih tanggal" }}</h3>
                    <strong v-if="selectedDay && Number(selectedDay.expense)" class="money money-neg">−{{ formatRupiah(selectedDay.expense, 0) }}</strong>
                </div>
                <div v-if="isLoading" role="status" aria-label="Memuat aktivitas tanggal">
                    <div v-for="i in 3" :key="i" class="skeleton-row"><span class="skeleton-block skeleton-dot" /><span class="skeleton-copy"><i class="skeleton-block skeleton-line" style="width: 62%" /><i class="skeleton-block skeleton-line" style="width: 42%; height: 8px" /></span></div>
                </div>
                <p v-else-if="selectedDayTransactions.length === 0" class="activity-calendar-empty">Hari ini bersih, gak ada catatan.</p>
                <ul v-else class="list">
                    <li v-for="tx in selectedDayTransactions" :key="tx.id">
                        <router-link :to="transactionLink(tx)" class="list-row">
                            <span class="cat-badge is-sm" :style="txStyle(tx)">{{ txBadge(tx) }}</span>
                            <span class="list-row-main">
                                <span class="list-row-title">{{ txTitle(tx) }}</span>
                                <span class="list-row-meta">{{ txMeta(tx) }}</span>
                            </span>
                            <span class="list-row-amount" :class="amountClass(tx)">{{ txAmount(tx) }}</span>
                        </router-link>
                    </li>
                </ul>
            </div>
        </section>

        <div v-else class="activity-list">
            <p v-if="isLoading && transactions.length" role="status" class="text-xs text-muted">Memperbarui transaksi…</p>
            <template v-if="isLoading && transactions.length === 0">
                <div v-for="i in 3" :key="i" class="activity-group">
                    <div class="skeleton-block skeleton-line" style="width: 128px; height: 14px" />
                    <div class="card card-tight"><div v-for="row in 3" :key="row" class="skeleton-row"><i class="skeleton-block skeleton-dot" /><span class="skeleton-copy"><i class="skeleton-block skeleton-line" style="width: 55%" /><i class="skeleton-block skeleton-line" style="width: 37%; height: 8px" /></span><i class="skeleton-block skeleton-line" style="width: 66px" /></div></div>
                </div>
            </template>

            <div v-else-if="groupedTransactions.length === 0" class="card">
                <EmptyState v-if="hasFilters" art="search" title="Gak ketemu nih" text="Coba kata kunci lain atau longgarkan filternya.">
                    <button type="button" class="btn btn-secondary btn-sm" @click="resetFilters">Reset filter</button>
                </EmptyState>
                <EmptyState v-else art="list" title="Belum ada catatan" text="Catat pengeluaran pertamamu, kopi pagi juga dihitung.">
                    <router-link to="/transactions/create" class="btn btn-primary btn-sm"><Plus aria-hidden="true" />Catat sekarang</router-link>
                </EmptyState>
            </div>

            <section v-for="group in groupedTransactions" v-else :key="group.dateLabel" class="activity-group">
                <header class="activity-day">
                    <h2>{{ group.dateLabel }}</h2>
                    <span class="money" :class="compareDecimal(group.dailyTotal, '0.00') >= 0 ? 'money-pos' : 'text-muted'">
                        {{ compareDecimal(group.dailyTotal, "0.00") >= 0 ? "+" : "−" }}{{ formatRupiah(group.dailyTotal.replace(/^-/, ""), 0) }}
                    </span>
                </header>
                <ul class="card card-tight list activity-card">
                    <li v-for="tx in group.transactions" :key="tx.id" class="list-row activity-row">
                        <router-link :to="transactionLink(tx)" class="activity-row-link">
                            <span class="cat-badge" :style="txStyle(tx)">{{ txBadge(tx) }}</span>
                            <span class="list-row-main">
                                <span class="list-row-title">{{ txTitle(tx) }}</span>
                                <span class="list-row-meta">{{ txMeta(tx) }}</span>
                            </span>
                            <span class="list-row-amount" :class="amountClass(tx)">{{ txAmount(tx) }}</span>
                        </router-link>
                        <div class="activity-actions">
                            <button v-if="!tx.financial_purpose" type="button" class="icon-btn is-sm hidden sm:inline-grid" title="Duplikat transaksi" aria-label="Duplikat transaksi" @click="duplicateTransaction(tx)"><Copy aria-hidden="true" /></button>
                            <router-link v-if="tx.is_locked" :to="transactionLink(tx)" class="icon-btn is-sm" title="Kelola di halaman asalnya" aria-label="Kelola di halaman asalnya"><ExternalLink aria-hidden="true" /></router-link>
                            <button v-else type="button" class="icon-btn is-sm is-danger" title="Hapus transaksi" aria-label="Hapus transaksi" @click="openDeleteModal(tx)"><Trash2 aria-hidden="true" /></button>
                        </div>
                    </li>
                </ul>
            </section>

            <button v-if="page < lastPage" type="button" :disabled="isLoading" class="btn btn-secondary mx-auto" @click="fetchTransactions(true)">
                {{ isLoading ? "Memuat…" : "Muat lebih banyak" }}
            </button>
        </div>

        <Sheet :open="isDeleteModalOpen" title="Hapus transaksi ini?" @close="closeDeleteModal">
            <p class="text-sm text-muted">
                <b class="text-ink">{{ transactionToDelete?.note || transactionToDelete?.category?.name || "Transaksi ini" }}</b>
                bakal dihapus dan saldo dompetnya dikembalikan.
            </p>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="closeDeleteModal">Gak jadi</button>
                <button type="button" class="btn btn-danger" :disabled="isDeleting" @click="handleDelete">
                    <Loader2 v-if="isDeleting" class="animate-spin" aria-hidden="true" />{{ isDeleting ? "Menghapus…" : "Ya, hapus" }}
                </button>
            </template>
        </Sheet>
    </div>
</template>

<style scoped>
.activity-switch { width: auto; }
.activity-switch .seg-item { gap: 6px; display: inline-flex; align-items: center; }
.activity-filters { display: flex; flex-direction: column; gap: 10px; }
@media (min-width: 1024px) {
    .activity-filters { flex-direction: row-reverse; align-items: center; justify-content: space-between; }
    .activity-filters .search-field { width: 320px; flex: none; }
}
.activity-chip-rail { display: flex; gap: 8px; overflow-x: auto; }
.activity-list { display: flex; flex-direction: column; gap: 22px; }
.activity-group { display: flex; flex-direction: column; gap: 8px; }
.activity-day { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; padding: 0 4px; }
.activity-day h2 { margin: 0; font-size: 13px; font-weight: 600; color: var(--ink-2); }
.activity-day .money { font-size: 13px; font-weight: 600; }
.activity-card { padding-top: 4px; padding-bottom: 4px; margin: 0; }
.activity-row { padding: 0; gap: 4px; }
.activity-row-link { display: flex; align-items: center; gap: 12px; flex: 1; min-width: 0; padding: 10px 0; color: inherit; text-decoration: none; border-radius: 12px; }
.activity-row-link:hover .list-row-title { color: var(--accent-ink); }
.activity-actions { display: flex; gap: 2px; flex: none; }
@media (hover: hover) and (min-width: 768px) {
    .activity-actions { opacity: 0; transition: opacity 160ms var(--ease); }
    .activity-row:hover .activity-actions, .activity-row:focus-within .activity-actions { opacity: 1; }
}

.activity-calendar { overflow: hidden; border: 1px solid var(--line); border-radius: 24px; background: var(--surface); }
.activity-calendar-toolbar { display: grid; grid-template-columns: 40px minmax(0, 1fr) 40px; align-items: center; gap: 12px; padding: 14px 16px; border-bottom: 1px solid var(--line-2); }
.activity-calendar-toolbar h2 { margin: 0; text-align: center; text-transform: capitalize; font-family: var(--ff-display); font-size: 16px; font-weight: 600; }
.activity-calendar-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; padding: 14px 16px; border-bottom: 1px solid var(--line-2); }
.activity-calendar-stats > div { display: flex; flex-direction: column; gap: 4px; min-width: 0; }
.activity-calendar-stats span { color: var(--muted); font-size: 11px; }
.activity-calendar-stats strong { overflow: hidden; font-size: clamp(14px, 2vw, 20px); font-weight: 600; text-overflow: ellipsis; white-space: nowrap; }
.activity-calendar-grid { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 5px; padding: 14px 16px 10px; }
.activity-calendar-weekday { display: grid; place-items: center; min-height: 26px; color: var(--muted); font-size: 11px; font-weight: 600; }
.activity-calendar-blank, .activity-calendar-skeleton { min-height: 80px; border-radius: 12px; }
.activity-calendar-day { position: relative; display: flex; flex-direction: column; align-items: flex-start; justify-content: space-between; min-width: 0; min-height: 80px; padding: 8px; border: 1px solid var(--line-2); border-radius: 12px; color: var(--ink); background: var(--surface-2); text-align: left; transition: transform 160ms var(--ease), border-color 160ms var(--ease); }
.activity-calendar-day:hover { border-color: var(--line-strong); }
.activity-calendar-day[style*="calendar-spend-tint"] { background: var(--calendar-spend-tint); }
.activity-calendar-day.is-selected { border-color: var(--accent); box-shadow: inset 0 0 0 1px var(--accent); }
.activity-calendar-day.is-today .activity-calendar-day-number { color: var(--accent-ink); }
.activity-calendar-day-number { font-size: 12px; font-weight: 600; }
.activity-calendar-day-amount { max-width: 100%; overflow: hidden; font-size: 11px; font-weight: 600; text-overflow: ellipsis; white-space: nowrap; font-variant-numeric: tabular-nums; }
.activity-calendar-income-dot { display: inline-block; width: 7px; height: 7px; flex: none; border-radius: 50%; background: var(--pos); }
.activity-calendar-day > .activity-calendar-income-dot { position: absolute; top: 10px; right: 9px; }
.activity-calendar-legend { display: flex; flex-wrap: wrap; gap: 8px 18px; padding: 0 16px 14px; color: var(--muted); font-size: 11px; }
.activity-calendar-legend > span { display: inline-flex; align-items: center; gap: 7px; }
.activity-calendar-heat-key { width: 18px; height: 10px; border-radius: 4px; background: color-mix(in srgb, var(--neg) 35%, var(--surface)); }
.activity-calendar-detail { padding: 16px; border-top: 1px solid var(--line-2); }
.activity-calendar-detail-head { display: flex; align-items: baseline; justify-content: space-between; gap: 16px; margin-bottom: 8px; }
.activity-calendar-detail-head h3 { margin: 0; text-transform: capitalize; font-family: var(--ff-display); font-size: 16px; font-weight: 600; }
.activity-calendar-empty { margin: 0; padding: 18px 12px; border: 1px dashed var(--line); border-radius: 14px; color: var(--muted); font-size: 13px; text-align: center; }
@media (max-width: 640px) {
    .activity-calendar-stats { gap: 8px; padding: 12px; }
    .activity-calendar-stats strong { font-size: 14px; }
    .activity-calendar-grid { gap: 4px; padding: 10px 8px 8px; }
    .activity-calendar-blank, .activity-calendar-skeleton, .activity-calendar-day { min-height: 56px; }
    .activity-calendar-day { padding: 6px 5px; border-radius: 10px; }
    .activity-calendar-day-amount { font-size: 9.5px; }
    .activity-calendar-day > .activity-calendar-income-dot { top: 7px; right: 6px; width: 6px; height: 6px; }
    .activity-calendar-legend { padding: 0 12px 12px; font-size: 10px; }
    .activity-calendar-detail { padding: 14px 12px; }
}
@media (prefers-reduced-motion: reduce) {
    .activity-calendar-day { transition: none; }
}
</style>
