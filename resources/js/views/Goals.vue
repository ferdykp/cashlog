<script setup>
// Target tabungan: split out of the old combined planning workspace.
import { formatQuantity, formatRupiah } from "@/utils/formatters";
import { addDecimal, compareDecimal, divideDecimal, multiplyDecimal } from "@/utils/decimal";
import { localDate } from "@/utils/dates";
import AnimatedMoney from "@/components/AnimatedMoney.vue";
import MoneyInput from "@/components/MoneyInput.vue";
import PageHeader from "@/components/ui/PageHeader.vue";
import GoalSummaryGrid from "@/components/financial/GoalSummaryGrid.vue";
import { useFinancialWorkspace } from "@/composables/useFinancialWorkspace";

const {
    route,
    router,
    notify,
    tab,
    showGoalForm,
    showGoalEditForm,
    goalEditForm,
    showAssetForm,
    showAssetEditForm,
    assetEditForm,
    deleteConfirmation,
    isDeletingRecord,
    deleteError,
    goals,
    goalFundingSummaries,
    accounts,
    cashAllocationSummary,
    assets,
    savingConsistency,
    monthlyTargetForm,
    selectedGoalId,
    selectedAssetId,
    loading,
    hasLoadedData,
    busy,
    error,
    templates,
    goalForm,
    contribution,
    editingContributionId,
    cashForm,
    itemForm,
    editingItemId,
    editingObligationId,
    obligationForm,
    assetForm,
    assetTrade,
    customPriceUnit,
    priceForm,
    assetAllocation,
    goalAssetAllocation,
    completeUnitsForm,
    historicalImport,
    pendingForm,
    selectedGoal,
    selectedAsset,
    selectedAssetUsesManualValue,
    accountChoices,
    totalGoalBudget,
    totalGoalFunding,
    displayGoals,
    newGoalBudget,
    effectivePriceUnit,
    tradePreview,
    normalizeError,
    notifyError,
    newIdempotencyKey,
    selectGoal,
    backToGoalList,
    openGoalEdit,
    updateGoalMetadata,
    backToAssetList,
    openAssetEdit,
    requestDelete,
    closeDeleteConfirmation,
    deleteSelectedRecord,
    addTemplate,
    lineTotal,
    fetchAll,
    saveMonthlyTarget,
    deleteMonthlyTarget,
    onAssetTradeTypeChange,
    refreshAll,
    createGoal,
    addContribution,
    editContribution,
    deleteContribution,
    allocateCash,
    addItem,
    editItem,
    removeItem,
    editObligation,
    removeObligation,
    addObligation,
    payObligation,
    createAsset,
    updateAssetMetadata,
    recordTrade,
    savePrice,
    completeRdpuUnits,
    addHistoryRow,
    removeHistoryRow,
    importAssetHistory,
    allocateAsset,
    allocateGoalAsset,
    transitionAsset,
    funding,
    contributions,
    contributionNextPage,
    contributionHasMore,
    cashHistory,
    fetchGoalDetails,
    loadMoreContributions,
    clearGoalDetails,
} = useFinancialWorkspace("goals");
</script>

<template>
    <main class="app-page financial-workspace">
        <PageHeader title="Target tabungan" subtitle="Mau nabung buat apa? Atur kebutuhannya, nanti aku bantu hitung tiap bulan." />

        <div v-if="loading && !hasLoadedData" class="financial-workspace-loading" role="status" aria-label="Memuat target">
            <div class="grid gap-3 sm:grid-cols-3"><article v-for="i in 3" :key="i" class="card space-y-3"><i class="skeleton-block skeleton-line" style="width:48%;height:9px"/><i class="skeleton-block skeleton-line" style="width:72%;height:22px"/></article></div>
            <div class="card space-y-4"><i class="skeleton-block skeleton-line" style="width:34%;height:16px"/><div v-for="i in 4" :key="i" class="skeleton-row"><i class="skeleton-block skeleton-dot"/><span class="skeleton-copy"><i class="skeleton-block skeleton-line" style="width:52%"/><i class="skeleton-block skeleton-line" style="width:35%;height:8px"/></span><i class="skeleton-block skeleton-line" style="width:62px"/></div></div>
            <span class="sr-only">Memuat target…</span>
        </div>
        <div v-else-if="error && !hasLoadedData" class="card">
            <p class="text-sm text-neg">{{ error }}</p>
            <button class="btn btn-primary mt-4" @click="fetchAll">Coba lagi</button>
        </div>

        <template v-else>
            <GoalSummaryGrid
                v-if="!selectedGoal"
                :total-budget="totalGoalBudget"
                :total-funding="totalGoalFunding"
                :active-count="goals.length"
            />
            <section
                class="goal-planner-layout"
                :class="selectedGoal ? 'is-detail-view' : 'is-list-view'"
            >
                <div
                    v-if="!selectedGoal"
                    class="goal-planner-sidebar space-y-4"
                >
                    <article
                        v-if="showGoalForm"
                        class="surface-card planner-card"
                    >
                        <div class="planner-card-heading">
                            <div>
                                <h2 class="font-bold">Buat target</h2>
                                <p>Pilih contoh, lalu sesuaikan anggarannya.</p>
                            </div>
                            <button
                                type="button"
                                class="goal-close-create"
                                aria-label="Tutup formulir target"
                                @click="showGoalForm = false"
                            >
                                ×
                            </button>
                        </div>
                        <div class="goal-template-list">
                            <button
                                v-for="name in Object.keys(templates)"
                                :key="name"
                                class="goal-template-chip"
                                @click="addTemplate(name)"
                            >
                                {{ name }}
                            </button>
                        </div>
                        <form
                            class="goal-create-form"
                            @submit.prevent="createGoal"
                        >
                            <label class="financial-field"
                                >Nama target<input
                                    v-model="goalForm.name"
                                    required
                                    placeholder="Contoh: Liburan akhir tahun"
                            /></label>
                            <label class="financial-field"
                                >Tanggal target<input
                                    v-model="goalForm.target_date"
                                    type="date"
                            /></label>
                            <div class="goal-budget-section">
                                <div class="goal-budget-heading">
                                    <span>Rincian anggaran</span
                                    ><button
                                        type="button"
                                        class="text-xs font-semibold text-primary-600"
                                        @click="
                                            goalForm.items.push({
                                                name: '',
                                                quantity: '1',
                                                unit_price: '',
                                            })
                                        "
                                    >
                                        + Tambah rincian
                                    </button>
                                </div>
                                <div
                                    v-for="(item, index) in goalForm.items"
                                    :key="index"
                                    class="goal-budget-line"
                                >
                                    <div class="goal-budget-line-heading">
                                        <label class="financial-field"
                                            >Kebutuhan<input
                                                v-model="item.name"
                                                placeholder="Contoh: Penginapan"
                                        /></label>
                                        <button
                                            type="button"
                                            class="goal-remove-button"
                                            aria-label="Hapus rincian"
                                            title="Hapus rincian"
                                            @click="
                                                goalForm.items.splice(index, 1)
                                            "
                                        >
                                            ×
                                        </button>
                                    </div>
                                    <div class="goal-budget-line-fields">
                                        <label class="financial-field"
                                            >Jumlah<MoneyInput
                                                v-model="item.quantity"
                                                min="0.0001"
                                                step="0.0001"
                                                :precision="4"
                                                :show-prefix="false"
                                                aria-label="Jumlah"
                                        /></label>
                                        <label class="financial-field"
                                            >Harga per unit<MoneyInput
                                                v-model="item.unit_price"
                                                min="0"
                                                step="0.01"
                                                placeholder="0"
                                                aria-label="Harga per unit"
                                        /></label>
                                    </div>
                                </div>
                            </div>
                            <div class="goal-budget-total">
                                <span>Total anggaran</span
                                ><strong>{{
                                    formatRupiah(newGoalBudget)
                                }}</strong>
                            </div>
                            <button
                                class="primary-button w-full"
                                :disabled="busy"
                            >
                                {{ busy ? "Menyimpan…" : "Simpan target" }}
                            </button>
                        </form>
                    </article>
                    <article class="surface-card planner-card goal-list-panel">
                        <div class="goal-list-heading">
                            <div>
                                <h2 class="font-bold">Target Anda</h2>
                                <p>Lihat progres setiap rencana keuangan.</p>
                            </div>
                            <button
                                type="button"
                                class="primary-button goal-add-button"
                                @click="showGoalForm = true"
                            >
                                <span>+</span> Buat target
                            </button>
                        </div>
                        <div v-if="!goals.length" class="goal-list-empty">
                            <span class="goal-empty-mark">◎</span>
                            <strong>Belum ada target</strong>
                            <p>
                                Buat target pertama untuk mulai merencanakan
                                kebutuhan Anda.
                            </p>
                            <button
                                type="button"
                                class="secondary-button"
                                @click="showGoalForm = true"
                            >
                                Buat target pertama
                            </button>
                        </div>
                        <div v-else class="goal-card-grid">
                            <button
                                v-for="goal in displayGoals"
                                :key="goal.id"
                                class="goal-list-card"
                                @click="selectGoal(goal.id)"
                            >
                                <div class="goal-list-card-copy">
                                    <span class="goal-list-card-icon">◎</span>
                                    <span class="goal-list-card-text">
                                        <strong>{{ goal.name }}</strong>
                                        <small>{{
                                            goal.target_date || "Tanpa tenggat"
                                        }}</small>
                                    </span>
                                    <svg
                                        class="goal-progress-ring"
                                        viewBox="0 0 48 48"
                                        role="img"
                                        :aria-label="`Progres pendanaan ${Math.round(Number(goal.funding_progress_percent) || 0)} persen`"
                                    >
                                        <circle
                                            class="goal-progress-track"
                                            cx="24"
                                            cy="24"
                                            r="20"
                                        />
                                        <circle
                                            class="goal-progress-value"
                                            cx="24"
                                            cy="24"
                                            r="20"
                                            :style="{
                                                strokeDasharray: '125.66',
                                                strokeDashoffset: `${125.66 - 1.2566 * Math.min(100, Math.max(0, Number(goal.funding_progress_percent) || 0))}`,
                                            }"
                                        />
                                        <text
                                            x="24"
                                            y="26"
                                            text-anchor="middle"
                                        >
                                            {{
                                                Math.round(
                                                    Number(
                                                        goal.funding_progress_percent,
                                                    ) || 0,
                                                )
                                            }}%
                                        </text>
                                    </svg>
                                </div>
                                <div class="goal-list-card-values">
                                    <span
                                        >{{
                                            formatRupiah(goal.funded_amount)
                                        }}
                                        terdanai</span
                                    >
                                    <b>{{
                                        formatRupiah(
                                            goal.budget_total ||
                                                goal.target_amount,
                                        )
                                    }}</b>
                                </div>
                                <div class="goal-list-progress-track">
                                    <span
                                        :style="{
                                            width: `${Math.min(100, Math.max(0, Number(goal.funding_progress_percent) || 0))}%`,
                                        }"
                                    ></span>
                                </div>
                                <span class="goal-list-open"
                                    >Lihat detail <span>›</span></span
                                >
                            </button>
                        </div>
                    </article>
                </div>

                <div v-if="selectedGoal" class="goal-detail-layout">
                    <div class="workspace-detail-toolbar">
                        <button
                            type="button"
                            class="workspace-back-button"
                            @click="backToGoalList"
                        >
                            <span aria-hidden="true">‹</span> Semua target
                        </button>
                        <button
                            type="button"
                            class="secondary-button"
                            @click="openGoalEdit"
                        >
                            {{
                                showGoalEditForm ? "Tutup edit" : "Edit target"
                            }}
                        </button>
                        <button
                            type="button"
                            class="workspace-delete-button"
                            :aria-label="`Hapus target ${selectedGoal.name}`"
                            @click="requestDelete('goal', selectedGoal)"
                        >
                            Hapus target
                        </button>
                    </div>
                    <form
                        v-if="showGoalEditForm"
                        class="surface-card grid gap-3 p-4 sm:grid-cols-[1fr_220px_auto] sm:items-end"
                        @submit.prevent="updateGoalMetadata"
                    >
                        <label class="financial-field"
                            >Nama target<input
                                v-model="goalEditForm.name"
                                required
                                maxlength="160"
                        /></label>
                        <label class="financial-field"
                            >Tanggal target<input
                                v-model="goalEditForm.target_date"
                                type="date"
                        /></label>
                        <button class="primary-button" :disabled="busy">
                            Simpan perubahan
                        </button>
                    </form>
                    <section class="surface-card goal-funding-card">
                        <div
                            class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"
                        >
                            <div>
                                <p
                                    class="text-xs font-semibold tracking-wide text-primary-600"
                                >
                                    Ruang target
                                </p>
                                <h2 class="mt-1 text-xl font-bold">
                                    {{ selectedGoal.name }}
                                </h2>
                                <p class="mt-1 text-xs text-ink-500">
                                    {{
                                        selectedGoal.target_date
                                            ? `Target ${selectedGoal.target_date}`
                                            : "Tanggal target belum ditentukan"
                                    }}
                                </p>
                            </div>
                            <button
                                class="rounded-xl border border-line-200 px-3 py-2 text-xs font-semibold"
                                @click="refreshAll"
                            >
                                Perbarui data
                            </button>
                        </div>
                        <div v-if="funding" class="goal-funding-metrics">
                            <div class="goal-funding-metric">
                                <p>Total anggaran</p>
                                <b>{{ formatRupiah(funding.budget_total) }}</b>
                            </div>
                            <div class="goal-funding-metric">
                                <p>Sudah dibayar</p>
                                <b>{{ formatRupiah(funding.paid_expenses) }}</b>
                            </div>
                            <div class="goal-funding-metric">
                                <p>Kas yang dialokasikan</p>
                                <b>{{
                                    formatRupiah(funding.allocated_cash)
                                }}</b>
                            </div>
                            <div class="goal-funding-metric is-highlight">
                                <p>Kesenjangan pendanaan</p>
                                <b>{{ formatRupiah(funding.funding_gap) }}</b>
                            </div>
                        </div>
                        <div
                            v-if="funding?.payment_readiness"
                            class="goal-payment-readiness"
                            :class="
                                funding.payment_readiness.ready
                                    ? 'is-ready'
                                    : 'needs-cash'
                            "
                        >
                            <b>{{
                                funding.payment_readiness.ready
                                    ? "Kas siap untuk pembayaran berikutnya"
                                    : "Perlu menyiapkan kas untuk pembayaran berikutnya"
                            }}</b>
                            <p>
                                {{ funding.payment_readiness.name }} jatuh tempo
                                {{ funding.payment_readiness.due_date }} ·
                                tersedia
                                {{
                                    formatRupiah(
                                        funding.payment_readiness
                                            .cash_available,
                                    )
                                }}
                                · kekurangan kas
                                {{
                                    formatRupiah(
                                        funding.payment_readiness
                                            .cash_shortfall,
                                    )
                                }}
                            </p>
                            <p
                                v-if="
                                    !funding.payment_readiness.ready &&
                                    compareDecimal(
                                        funding.allocated_assets_value,
                                        '0.00',
                                    ) > 0
                                "
                            >
                                Sebagian pendanaan berada dalam aset investasi
                                dan belum dihitung sebagai kas siap pakai.
                            </p>
                        </div>
                        <div v-if="funding" class="mt-4">
                            <div class="mb-1 flex justify-between text-xs">
                                <span
                                    >Cakupan pendanaan
                                    <b
                                        >{{
                                            funding.funding_coverage_percent
                                        }}%</b
                                    ></span
                                ><span>{{
                                    funding.monthly_funding_required
                                        ? `${formatRupiah(funding.monthly_funding_required)} / bulan`
                                        : "Atur tanggal target untuk proyeksi"
                                }}</span>
                            </div>
                            <div
                                class="h-2 overflow-hidden rounded-full bg-base-100"
                            >
                                <div
                                    class="h-full rounded-full bg-accent"
                                    :style="{
                                        width: `${funding.funding_coverage_percent}%`,
                                    }"
                                ></div>
                            </div>
                            <p class="mt-1 text-[11px] text-ink-500">
                                Cakupan menghitung biaya terbayar, kas yang
                                dialokasikan, dan nilai aset teralokasi. Jurnal
                                setoran ditampilkan terpisah.
                            </p>
                        </div>
                    </section>

                    <section class="goal-detail-grid">
                        <article class="surface-card goal-detail-card">
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <h3 class="font-bold">Rincian kebutuhan</h3>
                                <span class="text-xs text-ink-500"
                                    >{{
                                        selectedGoal.items?.length || 0
                                    }}
                                    item</span
                                >
                            </div>
                            <div
                                v-if="!selectedGoal.items?.length"
                                class="py-4 text-sm text-ink-500"
                            >
                                Tambahkan kebutuhan untuk membentuk anggaran
                                target.
                            </div>
                            <div
                                v-for="item in selectedGoal.items"
                                :key="item.id"
                                class="mt-3 rounded-xl border border-line-200 p-3"
                            >
                                <div class="flex justify-between gap-2">
                                    <div>
                                        <b class="text-sm">{{ item.name }}</b>
                                        <p class="text-xs text-ink-500">
                                            {{
                                                formatQuantity(item.quantity, 4)
                                            }}
                                            ×
                                            {{ formatRupiah(item.unit_price) }}
                                            · dibayar
                                            {{ formatRupiah(item.paid_amount) }}
                                        </p>
                                    </div>
                                    <div class="text-right">
                                        <b class="text-sm">{{
                                            formatRupiah(item.estimated_amount)
                                        }}</b
                                        ><button
                                            class="ml-2 text-xs font-semibold text-primary-600"
                                            @click="editItem(item)"
                                        >
                                            Edit</button
                                        ><button
                                            class="ml-2 text-xs text-expense-600"
                                            @click="removeItem(item)"
                                        >
                                            Hapus
                                        </button>
                                    </div>
                                </div>
                                <div
                                    v-for="obligation in item.obligations || []"
                                    :key="obligation.id"
                                    class="mt-2 flex items-center justify-between rounded-lg bg-base-50 px-2.5 py-2 text-xs"
                                >
                                    <span
                                        >{{ obligation.name }} ·
                                        {{
                                            obligation.due_date ||
                                            "tanpa tanggal"
                                        }}
                                        · sisa
                                        {{
                                            formatRupiah(
                                                obligation.remaining_amount,
                                            )
                                        }}</span
                                    >
                                    <div
                                        class="ml-2 flex shrink-0 flex-wrap justify-end gap-x-2 gap-y-1"
                                    >
                                        <button
                                            v-if="
                                                compareDecimal(
                                                    obligation.remaining_amount,
                                                    '0.00',
                                                ) > 0
                                            "
                                            class="font-semibold text-primary-600"
                                            @click="
                                                payObligation({
                                                    ...obligation,
                                                    item: item.name,
                                                })
                                            "
                                        >
                                            Bayar</button
                                        ><template
                                            v-if="
                                                compareDecimal(
                                                    obligation.paid_amount ||
                                                        '0.00',
                                                    '0.00',
                                                ) === 0
                                            "
                                            ><button
                                                class="font-semibold text-primary-600"
                                                @click="
                                                    editObligation(
                                                        item,
                                                        obligation,
                                                    )
                                                "
                                            >
                                                Edit</button
                                            ><button
                                                class="font-semibold text-expense-600"
                                                @click="
                                                    removeObligation(
                                                        item,
                                                        obligation,
                                                    )
                                                "
                                            >
                                                Hapus
                                            </button></template
                                        >
                                    </div>
                                </div>
                            </div>
                            <details class="workspace-form-disclosure">
                                <summary>Tambah rincian kebutuhan</summary>
                                <form
                                    class="goal-item-form mt-4 grid gap-2 sm:grid-cols-[1fr_95px_130px_auto]"
                                    @submit.prevent="addItem"
                                >
                                    <input
                                        v-model="itemForm.name"
                                        required
                                        class="rounded-xl border border-line-200 bg-paper-0 px-3 py-2 text-sm"
                                        placeholder="Nama kebutuhan"
                                    /><MoneyInput
                                        v-model="itemForm.quantity"
                                        min="0.0001"
                                        step="0.0001"
                                        :precision="4"
                                        :show-prefix="false"
                                        class="rounded-xl border border-line-200 bg-paper-0 px-3 py-2 text-sm"
                                        aria-label="Jumlah"
                                    /><MoneyInput
                                        v-model="itemForm.unit_price"
                                        min="0"
                                        step="0.01"
                                        required
                                        class="rounded-xl border border-line-200 bg-paper-0 px-3 py-2 text-sm"
                                        placeholder="0"
                                    />
                                    <div class="flex flex-wrap gap-2">
                                        <button
                                            class="primary-button"
                                            :disabled="busy"
                                        >
                                            {{
                                                editingItemId
                                                    ? "Simpan"
                                                    : "Tambah"
                                            }}</button
                                        ><button
                                            v-if="editingItemId"
                                            type="button"
                                            class="secondary-button"
                                            @click="
                                                editingItemId = null;
                                                itemForm = {
                                                    name: '',
                                                    quantity: '1',
                                                    unit_price: '',
                                                    notes: '',
                                                };
                                            "
                                        >
                                            Batal
                                        </button>
                                    </div>
                                </form>
                            </details>
                        </article>
                        <article class="surface-card p-5">
                            <h3 class="font-bold">Jadwal pembayaran</h3>
                            <p class="mt-1 text-xs text-ink-500">
                                Catat uang muka atau termin vendor, lalu
                                hubungkan transaksi saat membayar.
                            </p>
                            <details class="workspace-form-disclosure">
                                <summary>
                                    {{
                                        editingObligationId
                                            ? "Ubah jadwal pembayaran"
                                            : "Tambah jadwal pembayaran"
                                    }}
                                </summary>
                                <form
                                    class="goal-obligation-form mt-3 grid gap-2 sm:grid-cols-2"
                                    @submit.prevent="addObligation"
                                >
                                    <select
                                        v-model="obligationForm.goal_item_id"
                                        required
                                        aria-label="Kebutuhan untuk jadwal pembayaran"
                                        class="rounded-xl border border-line-200 bg-paper-0 px-3 py-2 text-sm"
                                    >
                                        <option value="" disabled>
                                            -- Pilih kebutuhan --
                                        </option>
                                        <option
                                            v-for="item in selectedGoal.items ||
                                            []"
                                            :key="item.id"
                                            :value="item.id"
                                        >
                                            {{ item.name }}
                                        </option></select
                                    ><input
                                        v-model="obligationForm.name"
                                        required
                                        class="rounded-xl border border-line-200 bg-paper-0 px-3 py-2 text-sm"
                                        placeholder="Contoh: DP 30%"
                                    /><MoneyInput
                                        v-model="obligationForm.amount"
                                        min="0.01"
                                        step="0.01"
                                        required
                                        aria-label="Nominal kewajiban pembayaran"
                                        class="rounded-xl border border-line-200 bg-paper-0 px-3 py-2 text-sm"
                                        placeholder="0"
                                    /><input
                                        v-model="obligationForm.due_date"
                                        type="date"
                                        aria-label="Tanggal jatuh tempo pembayaran"
                                        class="rounded-xl border border-line-200 bg-paper-0 px-3 py-2 text-sm"
                                    /><input
                                        v-model="obligationForm.payee"
                                        class="rounded-xl border border-line-200 bg-paper-0 px-3 py-2 text-sm sm:col-span-2"
                                        placeholder="Vendor / penerima (opsional)"
                                    />
                                    <div
                                        class="flex flex-wrap gap-2 sm:col-span-2"
                                    >
                                        <button
                                            class="primary-button"
                                            :disabled="busy"
                                        >
                                            {{
                                                editingObligationId
                                                    ? "Simpan perubahan"
                                                    : "Tambah jadwal"
                                            }}</button
                                        ><button
                                            v-if="editingObligationId"
                                            type="button"
                                            class="secondary-button"
                                            @click="
                                                editingObligationId = null;
                                                obligationForm = {
                                                    goal_item_id: '',
                                                    name: '',
                                                    amount: '',
                                                    due_date: '',
                                                    payee: '',
                                                };
                                            "
                                        >
                                            Batal
                                        </button>
                                    </div>
                                </form>
                            </details>
                            <div
                                v-if="funding?.upcoming_obligations?.length"
                                class="mt-4 space-y-2"
                            >
                                <div
                                    v-for="obligation in funding.upcoming_obligations"
                                    :key="obligation.id"
                                    class="flex items-center justify-between rounded-xl bg-base-50 p-3 text-xs"
                                >
                                    <div>
                                        <b
                                            >{{ obligation.name }} ·
                                            {{ obligation.item }}</b
                                        >
                                        <p class="text-ink-500">
                                            {{
                                                obligation.payee ||
                                                "Penerima belum diisi"
                                            }}
                                            ·
                                            {{ obligation.due_date }}
                                            <span
                                                v-if="obligation.overdue"
                                                class="text-expense-600"
                                                >· terlambat</span
                                            >
                                        </p>
                                    </div>
                                    <div class="text-right">
                                        <b>{{
                                            formatRupiah(
                                                obligation.remaining_amount,
                                            )
                                        }}</b
                                        ><button
                                            class="block font-semibold text-primary-600"
                                            @click="payObligation(obligation)"
                                        >
                                            Catat pembayaran
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div
                                v-else
                                class="mt-4 rounded-xl bg-base-50 p-3 text-xs text-ink-500"
                            >
                                Belum ada kewajiban pembayaran aktif.
                            </div>
                        </article>
                    </section>

                    <section class="goal-detail-grid">
                        <article class="surface-card goal-detail-card">
                            <h3 class="font-bold">Jurnal setoran manual</h3>
                            <p class="mt-1 text-xs text-ink-500">
                                Ini hanya catatan riwayat dan tidak mengubah
                                saldo, kas tersedia, atau progres pendanaan.
                                Untuk menyisihkan saldo akun ke target, gunakan
                                bagian Sisihkan uang untuk target.
                            </p>
                            <details class="workspace-form-disclosure">
                                <summary>
                                    {{
                                        editingContributionId
                                            ? "Edit catatan setoran"
                                            : "Tambah catatan setoran"
                                    }}
                                </summary>
                                <form
                                    class="goal-contribution-form mt-3 grid gap-2 sm:grid-cols-[1fr_140px_1fr_auto]"
                                    @submit.prevent="addContribution"
                                >
                                    <MoneyInput
                                        v-model="contribution.amount"
                                        min="0.01"
                                        step="0.01"
                                        required
                                        aria-label="Nominal setoran"
                                        class="rounded-xl border border-line-200 bg-paper-0 px-3 py-2 text-sm"
                                        placeholder="0"
                                    /><input
                                        v-model="contribution.date"
                                        type="date"
                                        required
                                        aria-label="Tanggal setoran"
                                        class="rounded-xl border border-line-200 bg-paper-0 px-3 py-2 text-sm"
                                    /><input
                                        v-model="contribution.note"
                                        class="rounded-xl border border-line-200 bg-paper-0 px-3 py-2 text-sm"
                                        placeholder="Catatan opsional"
                                    />
                                    <div class="flex flex-wrap gap-2">
                                        <button
                                            class="primary-button"
                                            :disabled="busy"
                                        >
                                            {{
                                                editingContributionId
                                                    ? "Simpan"
                                                    : "Catat"
                                            }}</button
                                        ><button
                                            v-if="editingContributionId"
                                            type="button"
                                            class="secondary-button"
                                            @click="
                                                editingContributionId = null;
                                                contribution = {
                                                    amount: '',
                                                    date: localDate(),
                                                    note: '',
                                                };
                                            "
                                        >
                                            Batal
                                        </button>
                                    </div>
                                </form>
                            </details>
                            <div
                                v-if="contributions.length"
                                class="mt-4 divide-y divide-line-200"
                            >
                                <div
                                    v-for="row in contributions"
                                    :key="row.id"
                                    class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm"
                                >
                                    <span
                                        >{{ row.date }}
                                        <small class="text-ink-500">{{
                                            row.note
                                        }}</small></span
                                    >
                                    <div class="flex items-center gap-2">
                                        <b>{{ formatRupiah(row.amount) }}</b
                                        ><button
                                            class="text-xs font-semibold text-primary-600"
                                            @click="editContribution(row)"
                                        >
                                            Edit</button
                                        ><button
                                            class="text-xs font-semibold text-expense-600"
                                            @click="deleteContribution(row)"
                                        >
                                            Hapus
                                        </button>
                                    </div>
                                </div>
                                <button
                                    v-if="contributionHasMore"
                                    class="mt-3 text-xs font-semibold text-primary-600"
                                    :disabled="busy"
                                    @click="loadMoreContributions"
                                >
                                    Muat setoran sebelumnya
                                </button>
                            </div>
                            <p v-else class="mt-4 text-xs text-ink-500">
                                Belum ada setoran. Saldo awal
                                {{
                                    formatRupiah(selectedGoal.opening_balance)
                                }}.
                            </p>
                        </article>
                        <article class="surface-card p-5">
                            <h3 class="font-bold">
                                Sisihkan uang untuk target
                            </h3>
                            <p class="mt-1 text-xs text-ink-500">
                                Pilih akun dan nominal yang sudah tersedia.
                                Ledger mencadangkan dana ini untuk target tanpa
                                memindahkan atau mengurangi saldo akun.
                            </p>
                            <details class="workspace-form-disclosure">
                                <summary>Alokasikan saldo rekening</summary>
                                <form
                                    class="mt-3 grid gap-2 sm:grid-cols-2"
                                    @submit.prevent="allocateCash"
                                >
                                    <select
                                        v-model="cashForm.account_id"
                                        required
                                        aria-label="Rekening untuk alokasi kas"
                                        class="rounded-xl border border-line-200 bg-paper-0 px-3 py-2 text-sm"
                                    >
                                        <option value="" disabled>
                                            -- Pilih rekening --
                                        </option>
                                        <option
                                            v-for="account in accountChoices"
                                            :key="account.id"
                                            :value="account.id"
                                        >
                                            {{ account.name }} · belum
                                            dialokasikan
                                            {{
                                                formatRupiah(
                                                    account.unallocated_cash,
                                                )
                                            }}
                                        </option></select
                                    ><select
                                        v-model="cashForm.action"
                                        required
                                        aria-label="Tindakan alokasi kas"
                                        class="rounded-xl border border-line-200 bg-paper-0 px-3 py-2 text-sm"
                                    >
                                        <option value="" disabled>
                                            -- Pilih tindakan alokasi --
                                        </option>
                                        <option value="allocate">
                                            Alokasikan
                                        </option>
                                        <option value="release">
                                            Lepaskan alokasi
                                        </option></select
                                    ><MoneyInput
                                        v-model="cashForm.amount"
                                        min="0.01"
                                        step="0.01"
                                        required
                                        aria-label="Nominal alokasi kas"
                                        class="rounded-xl border border-line-200 bg-paper-0 px-3 py-2 text-sm"
                                        placeholder="0"
                                    /><input
                                        v-model="cashForm.note"
                                        class="rounded-xl border border-line-200 bg-paper-0 px-3 py-2 text-sm"
                                        placeholder="Catatan opsional"
                                    /><button
                                        class="primary-button sm:col-span-2"
                                        :disabled="busy"
                                    >
                                        Simpan alokasi
                                    </button>
                                </form>
                            </details>
                            <div class="mt-4 space-y-1">
                                <div
                                    v-for="row in cashHistory"
                                    :key="row.id"
                                    class="flex justify-between text-xs text-ink-600"
                                >
                                    <span
                                        >{{ row.created_at?.slice(0, 10) }} ·
                                        {{ row.account?.name }} ·
                                        {{ row.action }}</span
                                    ><b>{{ formatRupiah(row.amount) }}</b>
                                </div>
                            </div>
                            <p v-if="funding" class="mt-3 text-xs text-ink-500">
                                Estimasi nilai aset yang dialokasikan:
                                {{
                                    formatRupiah(
                                        funding.allocated_assets_value,
                                    )
                                }}.
                            </p>
                        </article>
                        <article class="surface-card p-5 sm:col-span-2">
                            <h3 class="font-bold">
                                Sisihkan aset untuk {{ selectedGoal.name }}
                            </h3>
                            <p class="mt-1 text-xs text-ink-500">
                                Pilih gram emas atau unit RDPU yang tersedia.
                                Nilai aset mengikuti valuasi, sementara
                                kuantitas yang dialokasikan tetap.
                            </p>
                            <details class="workspace-form-disclosure mt-3">
                                <summary>Atur alokasi aset</summary>
                                <form
                                    class="mt-3 grid gap-3 sm:grid-cols-2"
                                    @submit.prevent="allocateGoalAsset"
                                >
                                    <label class="financial-field sm:col-span-2"
                                        >Aset<select
                                            v-model="
                                                goalAssetAllocation.asset_id
                                            "
                                            required
                                        >
                                            <option value="" disabled>
                                                -- Pilih aset --
                                            </option>
                                            <option
                                                v-for="asset in assets"
                                                :key="asset.id"
                                                :value="asset.id"
                                                :disabled="
                                                    asset.type === 'deposit' ||
                                                    (asset.type === 'rdpu' &&
                                                        [
                                                            'manual',
                                                            'value_only',
                                                        ].includes(
                                                            asset.valuation_mode,
                                                        ))
                                                "
                                            >
                                                {{ asset.name }} ·
                                                {{
                                                    asset.type === "gold"
                                                        ? `${formatQuantity(asset.quantity)} gram`
                                                        : asset.type ===
                                                            "deposit"
                                                          ? "Tidak mendukung alokasi unit"
                                                          : [
                                                                  "manual",
                                                                  "value_only",
                                                              ].includes(
                                                                  asset.valuation_mode,
                                                              )
                                                            ? "Unit tidak dicatat"
                                                            : `${formatQuantity(asset.quantity)} unit`
                                                }}
                                            </option>
                                        </select></label
                                    >
                                    <label class="financial-field"
                                        >Jumlah<MoneyInput
                                            v-model="
                                                goalAssetAllocation.quantity
                                            "
                                            min="0.00000001"
                                            step="0.00000001"
                                            :precision="8"
                                            :show-prefix="false"
                                            placeholder="Gram / unit"
                                            required
                                    /></label>
                                    <label class="financial-field"
                                        >Tindakan<select
                                            v-model="goalAssetAllocation.action"
                                            required
                                        >
                                            <option value="allocate">
                                                Sisihkan untuk target
                                            </option>
                                            <option value="release">
                                                Kurangi alokasi
                                            </option>
                                        </select></label
                                    >
                                    <button
                                        class="primary-button sm:col-span-2"
                                        :disabled="busy"
                                    >
                                        Simpan alokasi
                                    </button>
                                </form>
                            </details>
                            <div
                                v-if="funding?.allocated_assets?.length"
                                class="mt-4 divide-y divide-line-200"
                            >
                                <div
                                    v-for="row in funding.allocated_assets"
                                    :key="row.asset_id"
                                    class="flex flex-wrap justify-between gap-2 py-2 text-sm"
                                >
                                    <span
                                        >{{ row.name }} ·
                                        {{ formatQuantity(row.quantity) }}
                                        {{
                                            row.type === "gold"
                                                ? "gram"
                                                : "unit"
                                        }}</span
                                    ><b>{{
                                        row.value == null
                                            ? "Valuasi belum tersedia"
                                            : formatRupiah(row.value)
                                    }}</b>
                                </div>
                            </div>
                        </article>
                    </section>
                </div>
                <div
                    v-else
                    class="surface-card p-8 text-center text-sm text-ink-500"
                >
                    Pilih target atau buat target baru untuk melihat rincian.
                </div>
            </section>
        </template>

        <div
            v-if="deleteConfirmation"
            v-dialog="closeDeleteConfirmation"
            class="dialog-backdrop fixed inset-0 z-[70] flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm"
            @click.self="closeDeleteConfirmation"
        >
            <section
                class="w-full max-w-md overflow-hidden rounded-3xl border border-line-200 bg-paper-0 shadow-card"
                role="alertdialog"
                aria-modal="true"
                aria-labelledby="delete-record-title"
                aria-describedby="delete-record-description"
            >
                <div class="p-5 sm:p-6">
                    <span class="workspace-delete-icon" aria-hidden="true"
                        >!</span
                    >
                    <h2
                        id="delete-record-title"
                        class="mt-4 text-lg font-bold text-ink-900"
                    >
                        Hapus
                        {{
                            deleteConfirmation.type === "goal"
                                ? "target"
                                : "aset"
                        }}?
                    </h2>
                    <p
                        class="mt-2 break-words text-sm font-semibold text-ink-800"
                    >
                        {{ deleteConfirmation.name }}
                    </p>
                    <p
                        id="delete-record-description"
                        class="mt-2 text-sm leading-6 text-ink-600"
                    >
                        <template v-if="deleteConfirmation.type === 'goal'">
                            Target, rincian kebutuhan, jadwal pembayaran,
                            riwayat setoran, serta alokasi kas/aset khusus
                            target akan dihapus. Transaksi pembayaran yang sudah
                            tercatat tetap tersimpan dan saldo rekening tidak
                            berubah.
                        </template>
                        <template v-else>
                            Seluruh data aset, valuasi, riwayat transaksi, dan
                            alokasi ke target akan dihapus. Arus kas pembelian,
                            pencairan, serta refund terkait juga dihapus dan
                            saldo rekeningnya dibalik. Jika dana pencairan sudah
                            dipakai, saldo rekening dapat menjadi negatif.
                        </template>
                    </p>
                    <p
                        v-if="deleteError"
                        role="alert"
                        class="mt-3 text-sm font-semibold text-expense-600"
                    >
                        {{ deleteError }}
                    </p>
                </div>
                <div
                    class="flex flex-col-reverse gap-2 border-t border-line-200 bg-base-50 p-4 sm:flex-row sm:justify-end sm:px-6"
                >
                    <button
                        type="button"
                        class="secondary-button px-4"
                        :disabled="isDeletingRecord"
                        @click="closeDeleteConfirmation"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        class="workspace-delete-confirm px-4"
                        :disabled="isDeletingRecord"
                        @click="deleteSelectedRecord"
                    >
                        {{ isDeletingRecord ? "Menghapus…" : "Ya, hapus" }}
                    </button>
                </div>
            </section>
        </div>
    </main>
</template>
