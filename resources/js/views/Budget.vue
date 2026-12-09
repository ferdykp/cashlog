<!-- resources/js/views/Budget.vue -->
<script setup>
import { localDate, localMonth } from "@/utils/dates";
import { ref, onMounted, computed } from "vue";
import { storeToRefs } from "pinia";
import { useBudgetStore } from "@/stores/budget";
import { useCategoryStore } from "@/stores/category";
import { useNotificationStore } from "@/stores/notification";
import { formatRupiah } from "@/utils/formatters";
import AnimatedMoney from "@/components/AnimatedMoney.vue";
import MoneyInput from "@/components/MoneyInput.vue";
import PageHeader from "@/components/ui/PageHeader.vue";
import EmptyState from "@/components/ui/EmptyState.vue";
import Sheet from "@/components/ui/Sheet.vue";
import { categoryStyle, initials } from "@/lib/ui";
import { compareDecimal, subtractDecimal } from "@/utils/decimal";
import {
    Plus,
    Target,
    Utensils,
    Car,
    ShoppingBag,
    Zap,
    Tag,
    Pencil,
    Trash2,
    X,
    Loader2,
    AlertTriangle,
} from "@lucide/vue";

const budgetStore = useBudgetStore();
const categoryStore = useCategoryStore();
const notifyStore = useNotificationStore();

const {
    budgets,
    isLoading,
    totalBudgetLimit,
    totalBudgetSpent,
    totalBudgetPercentage,
    totalBudgetRemaining,
} = storeToRefs(budgetStore);
const monthLabel = computed(() => new Date(`${currentMonth.value}-01T00:00:00`).toLocaleDateString("id-ID", { month: "long", year: "numeric" }));
const { categories } = storeToRefs(categoryStore);

// Month Picker State
const currentMonth = ref(localMonth());

// Modal States
const isModalOpen = ref(false);
const isSubmitting = ref(false);
const editingBudgetId = ref(null);

// Delete Modal States
const isDeleteModalOpen = ref(false);
const budgetToDelete = ref(null);
const isDeleting = ref(false);

const form = ref({
    category_id: "",
    amount_limit: 0,
    start_date: `${currentMonth.value}-01`,
    period: "monthly",
});

// Formatter Input Limit Nominal
const formattedAmountLimit = computed({
    get: () => (form.value.amount_limit ? form.value.amount_limit : ""),
    set(newValue) {
        form.value.amount_limit = newValue ? String(newValue) : "0";
    },
});

const iconMap = {
    utensils: Utensils,
    car: Car,
    "shopping-bag": ShoppingBag,
    zap: Zap,
};

function getCategoryIcon(iconName) {
    return iconMap[iconName] || Tag;
}

const remainingDaysInMonth = computed(() => {
    const now = new Date();
    const lastDay = new Date(
        now.getFullYear(),
        now.getMonth() + 1,
        0,
    ).getDate();
    return Math.max(0, lastDay - now.getDate());
});

const isCopying = ref(false);
function previousMonth(month) {
    const [year, monthIndex] = month.split("-").map(Number);
    const date = new Date(year, monthIndex - 2, 1);
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, "0")}`;
}
async function copyPreviousMonth() {
    if (isCopying.value) return;
    isCopying.value = true;
    try {
        const result = await budgetStore.copyBudgets(
            previousMonth(currentMonth.value),
            currentMonth.value,
        );
        notifyStore.notify({
            message: result.copied
                ? result.message
                : "Bulan lalu belum punya anggaran untuk disalin.",
            type: result.copied ? "success" : "info",
        });
    } catch (error) {
        notifyStore.notify({
            message:
                error.response?.data?.message ||
                "Anggaran belum bisa disalin. Silakan coba lagi.",
            type: "error",
        });
    } finally {
        isCopying.value = false;
    }
}

onMounted(async () => {
    await Promise.all([
        budgetStore.fetchBudgets(currentMonth.value),
        categories.value.length === 0 ? categoryStore.fetchCategories() : null,
    ]);
});

function openModal(budgetToEdit = null) {
    if (budgetToEdit) {
        editingBudgetId.value = budgetToEdit.id;
        form.value = {
            category_id: budgetToEdit.category?.id,
            amount_limit: budgetToEdit.amount_limit,
            start_date: `${currentMonth.value}-01`,
            period: "monthly",
        };
    } else {
        editingBudgetId.value = null;
        const availableCategory = categories.value.find(
            (c) => c.type === "expense",
        );
        form.value = {
            category_id: availableCategory?.id || "",
            amount_limit: 0,
            start_date: `${currentMonth.value}-01`,
            period: "monthly",
        };
    }
    isModalOpen.value = true;
}

async function handleSaveBudget() {
    if (isSubmitting.value) return;
    if (!form.value.category_id || !form.value.amount_limit) return;

    isSubmitting.value = true;
    try {
        form.value.start_date = `${currentMonth.value}-01`;
        await budgetStore.saveBudget(form.value);
        notifyStore.notify({
            message: "Budget berhasil disimpan!",
            type: "success",
        });
        isModalOpen.value = false;
    } catch (err) {
        notifyStore.notify({
            message: err.response?.data?.message || "Gagal menyimpan budget.",
            type: "error",
        });
    } finally {
        isSubmitting.value = false;
    }
}

// Konfirmasi & Hapus Budget
function confirmDeleteBudget(budget) {
    budgetToDelete.value = budget;
    isDeleteModalOpen.value = true;
}

async function handleDeleteBudget() {
    if (isDeleting.value) return;
    if (!budgetToDelete.value) return;
    isDeleting.value = true;
    try {
        await budgetStore.deleteBudget(budgetToDelete.value.id);
        notifyStore.notify({
            message: "Limit budget berhasil dihapus.",
            type: "success",
        });
        isDeleteModalOpen.value = false;
    } catch (err) {
        notifyStore.notify({
            message: "Gagal menghapus budget.",
            type: "error",
        });
    } finally {
        isDeleting.value = false;
        budgetToDelete.value = null;
    }
}
</script>

<template>
    <div class="app-page budget-page">
        <PageHeader title="Anggaran" :subtitle="`Jatah belanja ${monthLabel}, tinggal ${remainingDaysInMonth} hari lagi.`">
            <button type="button" class="btn btn-primary" @click="openModal()"><Plus aria-hidden="true" />Atur jatah</button>
        </PageHeader>

        <section class="card card-lg budget-hero" aria-label="Ringkasan jatah bulan ini">
            <div class="stat">
                <span class="stat-label">Sudah kepakai</span>
                <span class="stat-value is-xl money"><AnimatedMoney :value="totalBudgetSpent" /></span>
                <span class="text-sm text-muted">dari <b class="money text-ink">{{ formatRupiah(totalBudgetLimit, 0) }}</b></span>
            </div>
            <div class="budget-hero-side">
                <p class="budget-hero-note">
                    <template v-if="!budgets.length">Belum ada jatah bulan ini.</template>
                    <template v-else-if="compareDecimal(totalBudgetRemaining, '0.00') > 0">Masih ada <b class="money">{{ formatRupiah(totalBudgetRemaining, 0) }}</b>, aman kok.</template>
                    <template v-else>Jatahnya udah habis, rem dulu ya.</template>
                </p>
                <div class="meter is-lg" :class="totalBudgetPercentage > 100 ? 'is-over' : totalBudgetPercentage >= 80 ? 'is-warn' : ''" role="progressbar" :aria-valuenow="totalBudgetPercentage" aria-valuemin="0" aria-valuemax="100" aria-label="Total jatah terpakai">
                    <i :style="{ transform: `scaleX(${Math.min(100, totalBudgetPercentage) / 100})` }" />
                </div>
                <div class="flex justify-between text-xs text-muted"><span>{{ totalBudgetPercentage }}% terpakai</span><span>{{ budgets.length }} kategori</span></div>
            </div>
        </section>

        <div v-if="isLoading" class="budget-grid">
            <div v-for="i in 4" :key="i" class="card"><div class="skeleton-row"><i class="skeleton-block skeleton-dot" /><span class="skeleton-copy"><i class="skeleton-block skeleton-line" style="width: 50%" /><i class="skeleton-block skeleton-line" style="width: 30%; height: 8px" /></span></div><i class="skeleton-block skeleton-line mt-3" style="height: 8px" /></div>
        </div>

        <div v-else-if="budgets.length === 0" class="card card-lg">
            <EmptyState art="budget" title="Belum ada jatah belanja" text="Kasih batas per kategori biar tahu kapan harus ngerem.">
                <button type="button" class="btn btn-primary btn-sm" @click="openModal()"><Plus aria-hidden="true" />Atur jatah pertama</button>
                <button type="button" class="btn btn-secondary btn-sm" :disabled="isCopying" @click="copyPreviousMonth">{{ isCopying ? "Menyalin…" : "Salin dari bulan lalu" }}</button>
            </EmptyState>
        </div>

        <ul v-else class="budget-grid stagger">
            <li v-for="b in budgets" :key="b.id" class="card budget-card cat-tone" :style="categoryStyle(b.category?.color)">
                <div class="budget-card-head">
                    <span class="cat-badge">{{ initials(b.category?.name || "?") }}</span>
                    <div class="min-w-0 flex-1">
                        <h3 class="budget-card-title">{{ b.category?.name }}</h3>
                        <span v-if="b.percentage > 100" class="badge badge-neg" role="status"><AlertTriangle aria-hidden="true" />Lewat batas</span>
                        <span v-else-if="b.percentage >= 80" class="badge badge-warn" role="status">Hampir habis</span>
                        <span v-else class="text-xs text-muted">{{ Math.round(b.percentage) }}% terpakai</span>
                    </div>
                    <div class="budget-card-actions">
                        <button type="button" class="icon-btn is-sm" :aria-label="`Ubah jatah ${b.category?.name || ''}`" @click="openModal(b)"><Pencil aria-hidden="true" /></button>
                        <button type="button" class="icon-btn is-sm is-danger" :aria-label="`Hapus jatah ${b.category?.name || ''}`" @click="confirmDeleteBudget(b)"><Trash2 aria-hidden="true" /></button>
                    </div>
                </div>
                <div class="meter is-lg" :class="b.percentage > 100 ? 'is-over' : b.percentage >= 80 ? 'is-warn' : ''" role="progressbar" :aria-valuenow="Math.round(b.percentage)" aria-valuemin="0" aria-valuemax="100" :aria-label="`${b.category?.name} terpakai ${Math.round(b.percentage)}%`">
                    <i :style="{ transform: `scaleX(${Math.min(100, b.percentage) / 100})` }" />
                </div>
                <div class="budget-card-foot">
                    <span class="money" :class="{ 'money-neg': compareDecimal(b.spent_amount, b.amount_limit) > 0 }">{{ formatRupiah(b.spent_amount, 0) }}</span>
                    <span class="text-muted">
                        <template v-if="compareDecimal(b.amount_limit, b.spent_amount) > 0">sisa {{ formatRupiah(subtractDecimal(b.amount_limit, b.spent_amount), 0) }}</template>
                        <template v-else>dari {{ formatRupiah(b.amount_limit, 0) }}</template>
                    </span>
                </div>
            </li>
        </ul>

        <Sheet :open="isModalOpen" :title="editingBudgetId ? 'Ubah jatah' : 'Atur jatah baru'" subtitle="Batas belanja per kategori untuk bulan ini." @close="isModalOpen = false">
            <form id="budget-form" class="flex flex-col gap-4" @submit.prevent="handleSaveBudget">
                <label class="field">
                    <span>Kategori</span>
                    <select v-model="form.category_id" required :disabled="!!editingBudgetId">
                        <option value="" disabled>Pilih kategori pengeluaran</option>
                        <option v-for="cat in categories.filter((c) => c.type === 'expense')" :key="cat.id" :value="cat.id">{{ cat.name }}</option>
                    </select>
                </label>
                <label class="field">
                    <span>Batas sebulan</span>
                    <MoneyInput v-model="formattedAmountLimit" required aria-label="Batas limit nominal" placeholder="0" class="money" />
                </label>
            </form>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="isModalOpen = false">Batal</button>
                <button type="submit" form="budget-form" class="btn btn-primary" :disabled="isSubmitting"><Loader2 v-if="isSubmitting" class="animate-spin" aria-hidden="true" />Simpan jatah</button>
            </template>
        </Sheet>

        <Sheet :open="isDeleteModalOpen" title="Hapus jatah ini?" @close="isDeleteModalOpen = false">
            <p class="text-sm text-muted">Jatah buat <b class="text-ink">{{ budgetToDelete?.category?.name }}</b> bulan ini bakal dihapus. Transaksinya tetap aman.</p>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="isDeleteModalOpen = false">Gak jadi</button>
                <button type="button" class="btn btn-danger" :disabled="isDeleting" @click="handleDeleteBudget"><Loader2 v-if="isDeleting" class="animate-spin" aria-hidden="true" />{{ isDeleting ? "Menghapus…" : "Ya, hapus" }}</button>
            </template>
        </Sheet>
    </div>
</template>

<style scoped>
.budget-hero { display: grid; gap: 20px; }
@media (min-width: 768px) { .budget-hero { grid-template-columns: 1fr minmax(260px, 360px); align-items: end; } }
.budget-hero-side { display: flex; flex-direction: column; gap: 10px; }
.budget-hero-note { margin: 0; font-size: 14px; color: var(--ink-2); }
.budget-grid { display: grid; gap: 12px; margin: 0; padding: 0; list-style: none; }
@media (min-width: 768px) { .budget-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
.budget-card { display: flex; flex-direction: column; gap: 14px; }
.budget-card-head { display: flex; align-items: center; gap: 12px; }
.budget-card-title { margin: 0 0 3px; font-family: var(--ff-display); font-size: 15px; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.budget-card-actions { display: flex; gap: 2px; }
.budget-card-foot { display: flex; justify-content: space-between; gap: 12px; font-size: 13px; }
.budget-card-foot .money { font-weight: 600; font-size: 15px; }
</style>
