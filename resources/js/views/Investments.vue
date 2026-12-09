<script setup>
// Investasi: split out of the old combined planning workspace.
import { formatQuantity, formatRupiah } from "@/utils/formatters";
import { addDecimal, compareDecimal, divideDecimal, multiplyDecimal } from "@/utils/decimal";
import { localDate } from "@/utils/dates";
import AnimatedMoney from "@/components/AnimatedMoney.vue";
import MoneyInput from "@/components/MoneyInput.vue";
import PageHeader from "@/components/ui/PageHeader.vue";
import AssetSavingConsistency from "@/components/financial/AssetSavingConsistency.vue";
import AssetSummaryGrid from "@/components/financial/AssetSummaryGrid.vue";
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
} = useFinancialWorkspace("assets");
</script>

<template>
    <main class="app-page financial-workspace">
        <PageHeader title="Investasi" subtitle="Pantau nilai emas, reksa dana, dan aset lain. Naik turunnya kelihatan jelas." />

        <div v-if="loading && !hasLoadedData" class="financial-workspace-loading" role="status" aria-label="Memuat investasi">
            <div class="grid gap-3 sm:grid-cols-3"><article v-for="i in 3" :key="i" class="card space-y-3"><i class="skeleton-block skeleton-line" style="width:48%;height:9px"/><i class="skeleton-block skeleton-line" style="width:72%;height:22px"/></article></div>
            <div class="card space-y-4"><i class="skeleton-block skeleton-line" style="width:34%;height:16px"/><div v-for="i in 4" :key="i" class="skeleton-row"><i class="skeleton-block skeleton-dot"/><span class="skeleton-copy"><i class="skeleton-block skeleton-line" style="width:52%"/><i class="skeleton-block skeleton-line" style="width:35%;height:8px"/></span><i class="skeleton-block skeleton-line" style="width:62px"/></div></div>
            <span class="sr-only">Memuat investasi…</span>
        </div>
        <div v-else-if="error && !hasLoadedData" class="card">
            <p class="text-sm text-neg">{{ error }}</p>
            <button class="btn btn-primary mt-4" @click="fetchAll">Coba lagi</button>
        </div>

        <template v-else>
            <AssetSummaryGrid v-if="!selectedAsset" :assets="assets" />
            <AssetSavingConsistency
                v-if="!selectedAsset"
                v-model="monthlyTargetForm"
                :summary="savingConsistency"
                :busy="busy"
                @save="saveMonthlyTarget"
                @delete="deleteMonthlyTarget"
            />
            <section
                class="asset-workspace-layout"
                :class="selectedAsset ? 'has-selected-asset' : 'is-list-view'"
            >
                <div v-if="!selectedAsset" class="asset-workspace-sidebar">
                    <article
                        v-if="showAssetForm"
                        class="surface-card planner-card"
                    >
                        <div class="planner-card-heading">
                            <div>
                                <h2 class="font-bold">Tambah aset</h2>
                                <p>
                                    Catat emas, RDPU, atau deposito dalam satu
                                    portofolio.
                                </p>
                            </div>
                            <button
                                type="button"
                                class="goal-close-create"
                                aria-label="Tutup formulir aset"
                                @click="showAssetForm = false"
                            >
                                ×
                            </button>
                        </div>
                        <form
                            class="asset-create-form"
                            @submit.prevent="createAsset"
                        >
                            <label class="financial-field"
                                >Jenis aset<select
                                    v-model="assetForm.type"
                                    required
                                >
                                    <option value="" disabled>
                                        -- Pilih jenis aset --
                                    </option>
                                    <option value="gold">Emas</option>
                                    <option value="rdpu">
                                        Reksa dana pasar uang
                                    </option>
                                    <option value="deposit">Deposito</option>
                                </select></label
                            >
                            <label class="financial-field"
                                >Nama aset<input
                                    v-model="assetForm.name"
                                    required
                                    :placeholder="
                                        assetForm.type === 'gold'
                                            ? 'Contoh: Emas digital Tring'
                                            : assetForm.type === 'rdpu'
                                              ? 'Contoh: Sucorinvest Money Market Fund'
                                              : assetForm.type === 'deposit'
                                                ? 'Contoh: Deposito BCA'
                                                : 'Pilih jenis aset terlebih dahulu'
                                    "
                            /></label>
                            <label class="financial-field"
                                >Penyedia / platform<input
                                    v-model="assetForm.provider"
                                    placeholder="Contoh: Tring, Bibit, BCA (opsional)"
                            /></label>
                            <label class="financial-field"
                                >Kode produk<input
                                    v-model="assetForm.identifier"
                                    placeholder="Opsional"
                            /></label>
                            <label
                                v-if="assetForm.type === 'gold'"
                                class="financial-field"
                                >Penyimpanan<select
                                    v-model="assetForm.storage_type"
                                    required
                                >
                                    <option value="" disabled>
                                        -- Pilih jenis penyimpanan --
                                    </option>
                                    <option value="physical">Emas fisik</option>
                                    <option value="digital">
                                        Emas digital
                                    </option>
                                </select></label
                            >
                            <div
                                v-if="assetForm.type === 'deposit'"
                                class="asset-opening-fields sm:col-span-2"
                            >
                                <label class="financial-field"
                                    >Tanggal penempatan<input
                                        v-model="assetForm.start_date"
                                        type="date"
                                        required
                                /></label>
                                <label class="financial-field"
                                    >Tanggal jatuh tempo<input
                                        v-model="assetForm.maturity_date"
                                        type="date"
                                        :min="assetForm.start_date"
                                        required
                                /></label>
                            </div>
                            <fieldset
                                class="asset-ownership-choice sm:col-span-2"
                            >
                                <legend>Asal kepemilikan</legend>
                                <label class="asset-ownership-option"
                                    ><input
                                        v-model="assetForm.ownership_source"
                                        type="radio"
                                        name="asset-ownership-source"
                                        value="existing"
                                        required
                                    /><span
                                        ><strong
                                            >Sudah dimiliki sebelum
                                            Ledger</strong
                                        ><small
                                            >Catat saldo awal tanpa mengurangi
                                            saldo rekening.</small
                                        ></span
                                    ></label
                                >
                                <label class="asset-ownership-option"
                                    ><input
                                        v-model="assetForm.ownership_source"
                                        type="radio"
                                        name="asset-ownership-source"
                                        value="new"
                                        required
                                    /><span
                                        ><strong
                                            >Pembelian atau penempatan
                                            baru</strong
                                        ><small
                                            >Catat nominal dan rekening yang
                                            digunakan.</small
                                        ></span
                                    ></label
                                >
                            </fieldset>
                            <div
                                v-if="assetForm.ownership_source === 'existing'"
                                class="asset-opening-fields sm:col-span-2"
                            >
                                <label
                                    v-if="assetForm.type === 'gold'"
                                    class="financial-field"
                                    >Jumlah emas saat ini (gram)<MoneyInput
                                        v-model="assetForm.initial_quantity"
                                        min="0.00000001"
                                        step="0.00000001"
                                        :precision="8"
                                        :show-prefix="false"
                                        placeholder="Contoh: 5 atau 0,5 gram"
                                        required
                                /></label>
                                <label v-else class="financial-field"
                                    >{{
                                        assetForm.type === "deposit"
                                            ? "Nilai deposito saat ini"
                                            : "Nilai portofolio saat ini"
                                    }}<MoneyInput
                                        v-model="
                                            assetForm.initial_current_value
                                        "
                                        min="0.01"
                                        step="0.01"
                                        placeholder="Nilai yang terlihat di aplikasi"
                                        required
                                /></label>
                                <label class="financial-field"
                                    >Modal awal / total setoran
                                    (opsional)<MoneyInput
                                        v-model="assetForm.initial_cost_basis"
                                        min="0"
                                        step="0.01"
                                        placeholder="Kosongkan jika belum diketahui"
                                    /><small class="asset-opening-help"
                                        >Tanpa modal yang diketahui, Ledger
                                        tidak menghitung untung/rugi.</small
                                    ></label
                                >
                                <label
                                    v-if="assetForm.type === 'gold'"
                                    class="financial-field"
                                    >Harga buyback per gram saat ini
                                    (opsional)<MoneyInput
                                        v-model="assetForm.initial_price"
                                        min="0.00000001"
                                        step="0.00000001"
                                        :precision="2"
                                        placeholder="Harga jual kembali saat ini (opsional)"
                                /></label>
                                <label
                                    v-if="assetForm.type !== 'deposit'"
                                    class="financial-field"
                                    >Tanggal mulai dicatat<input
                                        v-model="assetForm.initial_date"
                                        type="date"
                                        required
                                /></label>
                                <p class="asset-opening-notice sm:col-span-2">
                                    Saldo awal hanya menambah aset di Ledger.
                                    Rekening tidak berubah karena kepemilikan
                                    ini sudah ada sebelumnya.
                                </p>
                            </div>
                            <div
                                v-if="assetForm.ownership_source === 'new'"
                                class="asset-opening-fields sm:col-span-2"
                            >
                                <label class="financial-field"
                                    >{{
                                        assetForm.type === "deposit"
                                            ? "Nominal penempatan"
                                            : "Nominal pembelian"
                                    }}<MoneyInput
                                        v-model="assetForm.purchase_amount"
                                        min="1"
                                        step="1"
                                        placeholder="Jumlah uang yang dibayar"
                                        required
                                /></label>
                                <label
                                    v-if="assetForm.type === 'gold'"
                                    class="financial-field"
                                    >Emas yang diterima (gram)<MoneyInput
                                        v-model="assetForm.purchase_quantity"
                                        min="0.00000001"
                                        step="0.00000001"
                                        :precision="8"
                                        :show-prefix="false"
                                        placeholder="Contoh: 0,5 gram"
                                        required
                                /></label>
                                <label class="financial-field"
                                    >Rekening sumber<select
                                        v-model="
                                            assetForm.purchase_cash_account_id
                                        "
                                        required
                                    >
                                        <option value="" disabled>
                                            -- Pilih rekening sumber --
                                        </option>
                                        <option
                                            v-for="account in accountChoices"
                                            :key="account.id"
                                            :value="account.id"
                                        >
                                            {{ account.name }} ·
                                            {{ formatRupiah(account.balance) }}
                                        </option>
                                    </select></label
                                >
                                <label
                                    v-if="assetForm.type !== 'deposit'"
                                    class="financial-field"
                                    >Tanggal transaksi<input
                                        v-model="assetForm.purchase_date"
                                        type="date"
                                        required
                                /></label>
                                <p class="asset-opening-notice sm:col-span-2">
                                    Pembelian dicatat sebagai perpindahan kas ke
                                    aset, bukan pengeluaran konsumtif.
                                </p>
                            </div>
                            <button
                                class="primary-button w-full sm:col-span-2"
                                :disabled="busy || !assetForm.ownership_source"
                            >
                                {{
                                    assetForm.ownership_source === "new"
                                        ? "Buat aset & catat pembelian"
                                        : "Tambahkan saldo awal aset"
                                }}
                            </button>
                        </form>
                    </article>
                    <article class="surface-card planner-card asset-list-panel">
                        <div class="goal-list-heading">
                            <div>
                                <h2 class="font-bold">Portofolio aset</h2>
                                <p>
                                    Ringkasan nilai dan kepemilikan aset
                                    investasi Anda.
                                </p>
                            </div>
                            <button
                                type="button"
                                class="primary-button goal-add-button"
                                @click="showAssetForm = true"
                            >
                                <span>+</span> Tambah aset
                            </button>
                        </div>
                        <div v-if="!assets.length" class="goal-list-empty">
                            <span class="asset-empty-mark">Au</span>
                            <strong>Portofolio masih kosong</strong>
                            <p>
                                Tambahkan emas, RDPU, atau deposito untuk mulai
                                mencatat aset.
                            </p>
                            <button
                                type="button"
                                class="secondary-button"
                                @click="showAssetForm = true"
                            >
                                Tambah aset pertama
                            </button>
                        </div>
                        <div v-else class="asset-portfolio-grid">
                            <button
                                v-for="asset in assets"
                                :key="asset.id"
                                class="asset-portfolio-card"
                                @click="selectedAssetId = asset.id"
                            >
                                <div class="asset-portfolio-card-identity">
                                    <span
                                        class="asset-type-mark"
                                        :class="
                                            asset.type === 'gold'
                                                ? 'is-gold'
                                                : asset.type === 'deposit'
                                                  ? 'is-deposit'
                                                  : 'is-rdpu'
                                        "
                                        aria-hidden="true"
                                        >{{
                                            asset.type === "gold"
                                                ? "Au"
                                                : asset.type === "deposit"
                                                  ? "DP"
                                                  : "RD"
                                        }}</span
                                    >
                                    <span class="asset-identity-copy">
                                        <b>{{ asset.name }}</b>
                                        <small>{{
                                            asset.provider ||
                                            (asset.type === "gold"
                                                ? "Emas"
                                                : asset.type === "deposit"
                                                  ? "Deposito"
                                                  : "RDPU")
                                        }}</small>
                                    </span>
                                    <span class="asset-type-pill">{{
                                        asset.type === "gold"
                                            ? "Emas"
                                            : asset.type === "deposit"
                                              ? "Deposito"
                                              : "RDPU"
                                    }}</span>
                                </div>
                                <div class="asset-portfolio-card-value">
                                    <span>Nilai estimasi</span>
                                    <b>{{
                                        asset.estimated_value
                                            ? formatRupiah(
                                                  asset.estimated_value,
                                              )
                                            : "Belum ada valuasi"
                                    }}</b>
                                </div>
                                <div class="asset-portfolio-card-footer">
                                    <span>{{
                                        asset.type === "gold"
                                            ? `${formatQuantity(asset.quantity)} gram`
                                            : `${asset.type === "deposit" ? "Nilai deposito" : "Nilai portofolio"} ${formatRupiah(asset.manual_balance)}`
                                    }}</span>
                                    <span
                                        v-if="
                                            asset.type === 'gold'
                                                ? asset.unrealized_profit_loss !=
                                                  null
                                                : asset.total_profit_loss !=
                                                  null
                                        "
                                        :class="
                                            Number(
                                                asset.type === 'gold'
                                                    ? asset.unrealized_profit_loss
                                                    : asset.total_profit_loss,
                                            ) >= 0
                                                ? 'is-gain'
                                                : 'is-loss'
                                        "
                                        >{{
                                            formatRupiah(
                                                asset.type === "gold"
                                                    ? asset.unrealized_profit_loss
                                                    : asset.total_profit_loss,
                                            )
                                        }}</span
                                    >
                                </div>
                                <div class="asset-portfolio-card-open">
                                    Lihat detail <span>›</span>
                                </div>
                            </button>
                        </div>
                    </article>
                </div>
                <div v-if="selectedAsset" class="asset-detail-layout">
                    <div class="workspace-detail-toolbar">
                        <button
                            type="button"
                            class="workspace-back-button"
                            @click="backToAssetList"
                        >
                            <span aria-hidden="true">‹</span> Semua aset
                        </button>
                        <button
                            type="button"
                            class="secondary-button"
                            @click="openAssetEdit"
                        >
                            {{ showAssetEditForm ? "Tutup edit" : "Edit aset" }}
                        </button>
                        <button
                            type="button"
                            class="workspace-delete-button"
                            :aria-label="`Hapus aset ${selectedAsset.name}`"
                            title="Hapus aset dan data transaksinya"
                            @click="requestDelete('asset', selectedAsset)"
                        >
                            Hapus aset
                        </button>
                    </div>
                    <form
                        v-if="showAssetEditForm"
                        class="surface-card grid gap-3 p-4 sm:grid-cols-2"
                        @submit.prevent="updateAssetMetadata"
                    >
                        <label class="financial-field"
                            >Nama aset<input
                                v-model="assetEditForm.name"
                                required
                                maxlength="160"
                        /></label>
                        <label class="financial-field"
                            >Penyedia / platform<input
                                v-model="assetEditForm.provider"
                                maxlength="160"
                        /></label>
                        <label class="financial-field"
                            >Kode produk<input
                                v-model="assetEditForm.identifier"
                                maxlength="100"
                        /></label>
                        <label
                            v-if="selectedAsset.type === 'gold'"
                            class="financial-field"
                            >Penyimpanan<select
                                v-model="assetEditForm.storage_type"
                            >
                                <option value="">
                                    -- Pilih penyimpanan --
                                </option>
                                <option value="digital">Digital</option>
                                <option value="physical">Fisik</option>
                            </select></label
                        >
                        <template v-if="selectedAsset.type === 'deposit'"
                            ><label class="financial-field"
                                >Tanggal penempatan<input
                                    v-model="assetEditForm.start_date"
                                    type="date"
                                    required /></label
                            ><label class="financial-field"
                                >Tanggal jatuh tempo<input
                                    v-model="assetEditForm.maturity_date"
                                    type="date"
                                    :min="assetEditForm.start_date"
                                    required /></label
                        ></template>
                        <button
                            class="primary-button sm:col-span-2"
                            :disabled="busy"
                        >
                            Simpan detail aset
                        </button>
                    </form>
                    <section class="surface-card asset-detail-card">
                        <div class="asset-detail-heading">
                            <div>
                                <p
                                    class="text-xs font-semibold tracking-wide text-primary-600"
                                >
                                    {{
                                        selectedAsset.type === "gold"
                                            ? "Emas"
                                            : selectedAsset.type === "deposit"
                                              ? "Deposito"
                                              : "Reksa dana pasar uang"
                                    }}
                                </p>
                                <h2 class="mt-1 text-xl font-bold">
                                    {{ selectedAsset.name }}
                                </h2>
                                <p class="mt-1 text-xs text-ink-500">
                                    {{
                                        selectedAsset.provider ||
                                        "Penyedia belum dicatat"
                                    }}
                                    ·
                                    {{
                                        selectedAsset.identifier ||
                                        "Tanpa kode produk"
                                    }}
                                </p>
                            </div>
                            <div class="asset-detail-holding">
                                <b>{{
                                    selectedAsset.type === "gold"
                                        ? `${formatQuantity(selectedAsset.quantity)} gram`
                                        : `${selectedAsset.type === "deposit" ? "Nilai deposito" : "Nilai portofolio"} ${formatRupiah(selectedAsset.manual_balance)}`
                                }}</b>
                                <p v-if="selectedAsset.type === 'gold'">
                                    {{
                                        selectedAsset.cost_basis_known
                                            ? `Modal ${formatRupiah(selectedAsset.cost_basis)}`
                                            : "Modal historis belum diketahui"
                                    }}
                                </p>
                                <p v-if="selectedAsset.type === 'deposit'">
                                    Jatuh tempo
                                    {{
                                        selectedAsset.maturity_date ||
                                        "belum dicatat"
                                    }}
                                </p>
                            </div>
                        </div>
                        <div class="asset-valuation-grid">
                            <div>
                                <small>Nilai estimasi</small
                                ><b>{{
                                    selectedAsset.estimated_value
                                        ? formatRupiah(
                                              selectedAsset.estimated_value,
                                          )
                                        : "Belum dinilai"
                                }}</b>
                            </div>
                            <div>
                                <small>{{
                                    selectedAsset.type === "gold"
                                        ? "Harga buyback/gram"
                                        : selectedAsset.type === "deposit"
                                          ? "Nilai deposito terakhir"
                                          : selectedAssetUsesManualValue
                                            ? "Nilai portofolio terakhir"
                                            : "NAB per unit"
                                }}</small>
                                <b>{{
                                    selectedAsset.latest_price
                                        ? formatRupiah(
                                              selectedAsset.latest_price,
                                          )
                                        : "Belum dicatat"
                                }}</b>
                            </div>
                            <div>
                                <small>{{
                                    selectedAsset.type === "gold"
                                        ? "P/L belum terealisasi"
                                        : "Untung/rugi sejak mulai dicatat"
                                }}</small
                                ><b>{{
                                    (selectedAsset.type === "gold"
                                        ? selectedAsset.unrealized_profit_loss
                                        : selectedAsset.total_profit_loss) ==
                                    null
                                        ? "Belum tersedia"
                                        : formatRupiah(
                                              selectedAsset.type === "gold"
                                                  ? selectedAsset.unrealized_profit_loss
                                                  : selectedAsset.total_profit_loss,
                                          )
                                }}</b>
                            </div>
                        </div>
                        <details class="workspace-form-disclosure">
                            <summary>
                                {{
                                    selectedAsset.type === "gold"
                                        ? "Perbarui harga buyback"
                                        : selectedAsset.type === "deposit"
                                          ? "Perbarui nilai deposito"
                                          : selectedAssetUsesManualValue
                                            ? "Perbarui nilai portofolio"
                                            : "Perbarui NAB"
                                }}
                            </summary>
                            <form
                                class="asset-price-form"
                                @submit.prevent="savePrice"
                            >
                                <label class="financial-field"
                                    >{{
                                        selectedAsset.type === "gold"
                                            ? "Harga buyback per gram"
                                            : selectedAssetUsesManualValue
                                              ? "Total nilai saat ini"
                                              : "NAB terbaru per unit"
                                    }}<MoneyInput
                                        v-model="priceForm.price"
                                        :min="
                                            selectedAsset.type === 'gold' ||
                                            !selectedAssetUsesManualValue
                                                ? '0.00000001'
                                                : '0.01'
                                        "
                                        :step="
                                            selectedAsset.type === 'gold' ||
                                            !selectedAssetUsesManualValue
                                                ? '0.00000001'
                                                : '0.01'
                                        "
                                        :precision="
                                            selectedAsset.type === 'gold' ||
                                            !selectedAssetUsesManualValue
                                                ? 8
                                                : 2
                                        "
                                        required /></label
                                ><label class="financial-field"
                                    >Tanggal valuasi<input
                                        v-model="priceForm.captured_at"
                                        type="date"
                                        required /></label
                                ><label class="financial-field"
                                    >Sumber harga<input
                                        v-model="priceForm.source"
                                        placeholder="Contoh: platform / toko emas" /></label
                                ><button
                                    class="primary-button"
                                    :disabled="busy"
                                >
                                    {{
                                        selectedAsset.type === "gold"
                                            ? "Simpan harga buyback"
                                            : selectedAssetUsesManualValue
                                              ? "Simpan nilai terbaru"
                                              : "Simpan NAB"
                                    }}
                                </button>
                            </form>
                            <p class="mt-2 text-xs text-ink-500">
                                {{
                                    selectedAsset.type === "gold"
                                        ? "Nilai estimasi mengikuti harga buyback terbaru yang Anda catat."
                                        : selectedAssetUsesManualValue
                                          ? "Catat nilai terkini dari aplikasi penyedia. Ledger tidak meminta NAB atau unit."
                                          : "Masukkan NAB terbaru per unit. Nilai portofolio dihitung dari unit terkonfirmasi × NAB."
                                }}
                            </p>
                        </details>
                    </section>
                    <section class="grid gap-4 lg:grid-cols-2">
                        <article class="surface-card p-5">
                            <h3 class="font-bold">Catat transaksi aset</h3>
                            <details class="workspace-form-disclosure">
                                <summary>
                                    Catat pembelian atau pencairan
                                </summary>
                                <p class="mt-2 text-xs text-ink-500">
                                    {{
                                        selectedAssetUsesManualValue
                                            ? "Catat nominal transaksi. Perubahan nilai RDPU atau deposito diperbarui terpisah dari aplikasi penyedia."
                                            : "Catat transaksi sesuai bukti pembelian atau penjualan."
                                    }}
                                </p>
                                <form
                                    class="asset-trade-form"
                                    @submit.prevent="recordTrade"
                                >
                                    <label class="financial-field"
                                        >Jenis transaksi<select
                                            v-model="assetTrade.type"
                                            required
                                            @change="onAssetTradeTypeChange"
                                        >
                                            <option value="" disabled>
                                                -- Pilih jenis transaksi --
                                            </option>
                                            <option value="purchase">
                                                {{
                                                    selectedAsset.type ===
                                                    "gold"
                                                        ? "Pembelian"
                                                        : selectedAsset.type ===
                                                            "deposit"
                                                          ? "Penempatan deposito"
                                                          : "Pembelian RDPU"
                                                }}
                                            </option>
                                            <option value="sale">
                                                {{
                                                    selectedAsset.type ===
                                                    "gold"
                                                        ? "Penjualan"
                                                        : selectedAsset.type ===
                                                            "deposit"
                                                          ? "Pencairan deposito"
                                                          : "Pencairan RDPU"
                                                }}
                                            </option>
                                        </select></label
                                    >
                                    <label
                                        v-if="selectedAsset.type === 'gold'"
                                        class="financial-field"
                                        >Mode input<select
                                            v-model="assetTrade.form_mode"
                                        >
                                            <option value="simple">
                                                Sederhana
                                            </option>
                                            <option value="detailed">
                                                Detail
                                            </option>
                                        </select></label
                                    >
                                    <label
                                        v-if="
                                            assetTrade.form_mode ===
                                                'detailed' &&
                                            selectedAsset.type === 'gold'
                                        "
                                        class="financial-field"
                                        >Cara hitung<select
                                            v-model="assetTrade.calc_mode"
                                            required
                                        >
                                            <option value="" disabled>
                                                -- Pilih cara hitung --
                                            </option>
                                            <option value="by_quantity">
                                                Hitung dari
                                                {{
                                                    selectedAsset.type ===
                                                    "gold"
                                                        ? "gram"
                                                        : "unit"
                                                }}
                                            </option>
                                            <option value="by_amount">
                                                Hitung dari nominal
                                            </option>
                                            <option value="actual">
                                                Masukkan data aktual
                                            </option>
                                        </select></label
                                    >
                                    <label
                                        v-if="
                                            selectedAsset.type === 'rdpu' &&
                                            !selectedAssetUsesManualValue &&
                                            assetTrade.type === 'purchase'
                                        "
                                        class="financial-field"
                                        >Status pembelian<select
                                            v-model="assetTrade.status"
                                            required
                                        >
                                            <option value="" disabled>
                                                -- Pilih status pembelian --
                                            </option>
                                            <option value="pending">
                                                Belum dikonfirmasi
                                            </option>
                                            <option value="confirmed">
                                                Sudah dikonfirmasi
                                            </option>
                                        </select></label
                                    >
                                    <label class="financial-field"
                                        >{{
                                            assetTrade.type === "sale"
                                                ? "Rekening penerima"
                                                : "Rekening sumber"
                                        }}<select
                                            v-model="assetTrade.cash_account_id"
                                            :required="
                                                assetTrade.type === 'sale' ||
                                                (assetTrade.type ===
                                                    'purchase' &&
                                                    (selectedAsset.type ===
                                                        'gold' ||
                                                        selectedAssetUsesManualValue ||
                                                        assetTrade.status ===
                                                            'confirmed' ||
                                                        assetTrade.cash_debited))
                                            "
                                        >
                                            <option value="">
                                                {{
                                                    assetTrade.type === "sale"
                                                        ? "-- Tanpa rekening tujuan --"
                                                        : "-- Tanpa rekening sumber --"
                                                }}
                                            </option>
                                            <option
                                                v-for="account in accountChoices"
                                                :key="account.id"
                                                :value="account.id"
                                            >
                                                {{ account.name }}
                                                <template
                                                    v-if="
                                                        assetTrade.type !==
                                                        'sale'
                                                    "
                                                >
                                                    · belum dialokasikan
                                                    {{
                                                        formatRupiah(
                                                            account.unallocated_cash,
                                                        )
                                                    }}
                                                </template>
                                            </option>
                                        </select></label
                                    >
                                    <label class="financial-field"
                                        >{{
                                            selectedAsset.type !== "gold"
                                                ? assetTrade.type === "sale"
                                                    ? selectedAsset.type ===
                                                      "deposit"
                                                        ? "Nominal pencairan"
                                                        : "Nominal pencairan"
                                                    : selectedAsset.type ===
                                                        "deposit"
                                                      ? "Nominal penempatan"
                                                      : "Nominal pembelian"
                                                : "Nominal transaksi"
                                        }}<MoneyInput
                                            v-model="assetTrade.amount"
                                            min="0"
                                            step="0.01"
                                            required
                                            :placeholder="
                                                assetTrade.type === 'sale'
                                                    ? 'Hasil jual aktual'
                                                    : 'Nominal transaksi'
                                            "
                                    /></label>
                                    <label
                                        v-if="
                                            selectedAsset.type === 'gold' ||
                                            (selectedAsset.type === 'rdpu' &&
                                                !selectedAssetUsesManualValue &&
                                                (assetTrade.type === 'sale' ||
                                                    assetTrade.status ===
                                                        'confirmed'))
                                        "
                                        class="financial-field"
                                        >{{
                                            selectedAsset.type === "gold"
                                                ? "Berat emas"
                                                : "Jumlah unit"
                                        }}<MoneyInput
                                            v-model="assetTrade.quantity"
                                            min="0.00000001"
                                            step="0.00000001"
                                            :precision="8"
                                            :show-prefix="false"
                                            :placeholder="
                                                selectedAsset.type === 'gold'
                                                    ? 'Gram'
                                                    : 'Unit'
                                            "
                                    /></label>
                                    <label
                                        v-if="
                                            assetTrade.form_mode ===
                                                'detailed' &&
                                            (selectedAsset.type === 'gold' ||
                                                (selectedAsset.type ===
                                                    'rdpu' &&
                                                    assetTrade.type ===
                                                        'purchase' &&
                                                    assetTrade.status ===
                                                        'confirmed'))
                                        "
                                        class="financial-field"
                                        >{{
                                            selectedAsset.type === "gold"
                                                ? "Harga satuan"
                                                : "NAB saat pembelian (opsional)"
                                        }}<MoneyInput
                                            v-model="assetTrade.unit_price"
                                            min="0.00000001"
                                            step="0.00000001"
                                            :precision="8"
                                            :placeholder="'Harga per satuan harga'"
                                    /></label>
                                    <label
                                        v-if="
                                            assetTrade.form_mode ===
                                                'detailed' &&
                                            selectedAsset.type === 'gold'
                                        "
                                        class="financial-field"
                                        >Basis harga<select
                                            v-model="
                                                assetTrade.price_unit_grams
                                            "
                                            required
                                        >
                                            <option value="" disabled>
                                                -- Pilih basis harga --
                                            </option>
                                            <option value="0.01000000">
                                                Per 0,01 gram
                                            </option>
                                            <option value="0.10000000">
                                                Per 0,1 gram
                                            </option>
                                            <option value="1.00000000">
                                                Per 1 gram
                                            </option>
                                            <option value="custom">
                                                Satuan khusus…
                                            </option>
                                        </select></label
                                    >
                                    <label
                                        v-if="
                                            assetTrade.form_mode ===
                                                'detailed' &&
                                            selectedAsset.type === 'gold' &&
                                            assetTrade.price_unit_grams ===
                                                'custom'
                                        "
                                        class="financial-field"
                                        >Gram per satuan harga<MoneyInput
                                            v-model="customPriceUnit"
                                            min="0.00000001"
                                            step="0.00000001"
                                            :precision="8"
                                            :show-prefix="false"
                                            placeholder="Contoh: 0,5"
                                    /></label>
                                    <label
                                        v-if="
                                            assetTrade.form_mode === 'detailed'
                                        "
                                        class="financial-field"
                                        >Biaya transaksi<MoneyInput
                                            v-model="assetTrade.fees"
                                            min="0"
                                            step="0.01"
                                            placeholder="Opsional"
                                    /></label>
                                    <label class="financial-field"
                                        >Tanggal transaksi<input
                                            v-model="
                                                assetTrade.transaction_date
                                            "
                                            type="date"
                                            required
                                    /></label>
                                    <label
                                        v-if="
                                            selectedAsset.type === 'rdpu' &&
                                            !selectedAssetUsesManualValue &&
                                            assetTrade.type === 'purchase' &&
                                            assetTrade.status === 'pending'
                                        "
                                        class="flex items-center gap-2 text-xs sm:col-span-2"
                                        ><input
                                            v-model="assetTrade.cash_debited"
                                            type="checkbox"
                                        />Dana sudah benar-benar keluar dari
                                        rekening</label
                                    >
                                    <div
                                        v-if="selectedAsset.type === 'gold'"
                                        class="asset-trade-preview"
                                    >
                                        Pratinjau:
                                        {{
                                            formatQuantity(
                                                tradePreview.quantity,
                                            )
                                        }}
                                        gram ·
                                        {{ formatRupiah(tradePreview.amount) }}
                                        <span v-if="assetTrade.unit_price">
                                            pada harga
                                            {{
                                                formatRupiah(
                                                    assetTrade.unit_price,
                                                )
                                            }}
                                            /
                                            {{ effectivePriceUnit }} gram</span
                                        >
                                    </div>
                                    <div v-else class="asset-trade-preview">
                                        Nominal yang dicatat:
                                        {{ formatRupiah(tradePreview.amount) }}
                                    </div>
                                    <p
                                        v-if="selectedAssetUsesManualValue"
                                        class="asset-opening-notice sm:col-span-2"
                                    >
                                        Catat nominal pembelian atau pencairan.
                                        Nilai aset bertambah/berkurang sesuai
                                        nominal; untuk mencerminkan imbal hasil,
                                        perbarui nilai terkini dari aplikasi
                                        penyedia.
                                    </p>
                                    <label class="financial-field sm:col-span-2"
                                        >Catatan<input
                                            v-model="assetTrade.notes"
                                            placeholder="Opsional"
                                    /></label>
                                    <button
                                        class="primary-button sm:col-span-2"
                                        :disabled="busy"
                                    >
                                        Catat transaksi
                                    </button>
                                </form>
                                <p class="mt-2 text-[11px] text-ink-500">
                                    Transaksi aset tidak dihitung sebagai
                                    pemasukan/pengeluaran konsumtif. Saldo
                                    rekening berubah hanya jika arus kas aktual
                                    dicatat.
                                </p>
                            </details>
                            <details
                                v-if="
                                    !selectedAssetUsesManualValue &&
                                    selectedAsset.type !== 'deposit'
                                "
                                class="workspace-form-disclosure"
                            >
                                <summary>Impor histori investasi</summary>
                                <p class="mt-2 text-xs text-ink-500">
                                    Masukkan pembelian dan penjualan lama dalam
                                    urutan tanggal. Histori tidak membuat arus
                                    kas saat ini. Jika ada saldo awal, saldo
                                    unit akhirnya harus sama.
                                </p>
                                <label
                                    v-if="
                                        (selectedAsset.transactions || []).some(
                                            (tx) =>
                                                tx.origin === 'opening' &&
                                                !tx.superseded_at,
                                        )
                                    "
                                    class="mt-3 flex items-start gap-2 rounded-xl bg-base-50 p-3 text-sm"
                                    ><input
                                        v-model="
                                            historicalImport.reconcile_opening
                                        "
                                        type="checkbox"
                                        required
                                    /><span
                                        >Ganti saldo awal dengan rincian
                                        pembelian lama yang saya masukkan.</span
                                    ></label
                                >
                                <form
                                    class="mt-3 grid gap-3"
                                    @submit.prevent="importAssetHistory"
                                >
                                    <div
                                        v-for="(
                                            row, index
                                        ) in historicalImport.transactions"
                                        :key="index"
                                        class="grid gap-2 rounded-xl border border-line-200 p-3 sm:grid-cols-2"
                                    >
                                        <label class="financial-field"
                                            >Aktivitas<select
                                                v-model="row.action"
                                            >
                                                <option value="purchase">
                                                    Pembelian
                                                </option>
                                                <option value="sale">
                                                    {{
                                                        selectedAsset.type ===
                                                        "gold"
                                                            ? "Penjualan"
                                                            : "Pencairan"
                                                    }}
                                                </option>
                                            </select></label
                                        >
                                        <label class="financial-field"
                                            >Tanggal pembelian<input
                                                v-model="row.transaction_date"
                                                type="date"
                                                required
                                        /></label>
                                        <label class="financial-field"
                                            >{{
                                                row.action === "purchase"
                                                    ? selectedAsset.type ===
                                                      "gold"
                                                        ? "Nominal pembelian"
                                                        : "Nominal investasi"
                                                    : "Hasil penjualan/pencairan"
                                            }}<MoneyInput
                                                v-model="row.amount"
                                                min="0.01"
                                                step="0.01"
                                                placeholder="Nominal aktual"
                                                required
                                        /></label>
                                        <label class="financial-field"
                                            >{{
                                                row.action === "purchase"
                                                    ? selectedAsset.type ===
                                                      "gold"
                                                        ? "Gram diterima"
                                                        : "Unit dibeli"
                                                    : selectedAsset.type ===
                                                        "gold"
                                                      ? "Gram dijual"
                                                      : "Unit dicairkan"
                                            }}<MoneyInput
                                                v-model="row.quantity"
                                                min="0.00000001"
                                                step="0.00000001"
                                                :precision="8"
                                                :show-prefix="false"
                                                placeholder="Jumlah aktual"
                                                required
                                        /></label>
                                        <label class="financial-field"
                                            >Harga per gram / NAB per unit
                                            (opsional)<MoneyInput
                                                v-model="row.unit_price"
                                                min="0.00000001"
                                                step="0.00000001"
                                                :precision="8"
                                                placeholder="Otomatis dari nominal ÷ jumlah"
                                        /></label>
                                        <label class="financial-field"
                                            >Biaya transaksi<MoneyInput
                                                v-model="row.fees"
                                                min="0"
                                                step="0.01"
                                                placeholder="0"
                                        /></label>
                                        <label class="financial-field"
                                            >Catatan<input
                                                v-model="row.notes"
                                                placeholder="Opsional"
                                        /></label>
                                        <button
                                            v-if="
                                                historicalImport.transactions
                                                    .length > 1
                                            "
                                            type="button"
                                            class="secondary-button sm:col-span-2"
                                            @click="removeHistoryRow(index)"
                                        >
                                            Hapus baris ini
                                        </button>
                                    </div>
                                    <div class="flex flex-wrap gap-2">
                                        <button
                                            type="button"
                                            class="secondary-button"
                                            @click="addHistoryRow"
                                        >
                                            Tambah transaksi lama</button
                                        ><button
                                            class="primary-button"
                                            :disabled="busy"
                                        >
                                            Impor
                                            {{
                                                historicalImport.transactions
                                                    .length
                                            }}
                                            transaksi
                                        </button>
                                    </div>
                                </form>
                            </details>
                        </article>
                        <article class="surface-card p-5">
                            <h3 class="font-bold">Alokasikan aset ke target</h3>
                            <p class="mt-1 text-xs text-ink-500">
                                {{
                                    selectedAsset.type === "gold"
                                        ? "Jumlah emas dicadangkan untuk target sesuai valuasi terbaru."
                                        : "Aset nilai manual dicatat terpisah dan tidak membutuhkan alokasi unit."
                                }}
                            </p>
                            <details
                                v-if="
                                    !selectedAssetUsesManualValue &&
                                    selectedAsset.type !== 'deposit'
                                "
                                class="workspace-form-disclosure"
                            >
                                <summary>Alokasikan aset ke target</summary>
                                <form
                                    class="mt-3 grid gap-2 sm:grid-cols-2"
                                    @submit.prevent="allocateAsset"
                                >
                                    <select
                                        v-model="assetAllocation.goal_id"
                                        required
                                        aria-label="Target alokasi aset"
                                        class="rounded-xl border border-line-200 bg-paper-0 px-3 py-2 text-sm"
                                    >
                                        <option value="" disabled>
                                            -- Pilih target --
                                        </option>
                                        <option
                                            v-for="goal in goals"
                                            :key="goal.id"
                                            :value="goal.id"
                                        >
                                            {{ goal.name }}
                                        </option></select
                                    ><MoneyInput
                                        v-model="assetAllocation.quantity"
                                        min="0.00000001"
                                        step="0.00000001"
                                        :precision="8"
                                        :show-prefix="false"
                                        required
                                        aria-label="Jumlah aset untuk dialokasikan"
                                        class="rounded-xl border border-line-200 bg-paper-0 px-3 py-2 text-sm"
                                        :placeholder="
                                            selectedAsset.type === 'gold'
                                                ? 'Gram'
                                                : 'Unit penyertaan'
                                        "
                                    /><select
                                        v-model="assetAllocation.action"
                                        required
                                        aria-label="Tindakan alokasi aset"
                                        class="rounded-xl border border-line-200 bg-paper-0 px-3 py-2 text-sm"
                                    >
                                        <option value="" disabled>
                                            -- Pilih tindakan alokasi --
                                        </option>
                                        <option value="allocate">
                                            Alokasikan
                                        </option>
                                        <option value="release">
                                            Lepaskan
                                        </option></select
                                    ><button
                                        class="primary-button"
                                        :disabled="busy"
                                    >
                                        Simpan
                                    </button>
                                </form>
                            </details>
                            <p
                                v-if="
                                    selectedAssetUsesManualValue ||
                                    selectedAsset.type === 'deposit'
                                "
                                class="mt-3 rounded-xl bg-base-50 p-3 text-xs"
                            >
                                {{
                                    selectedAsset.type === "deposit"
                                        ? "Deposito dicatat sebagai nilai tersimpan dan belum dapat dialokasikan berdasarkan unit."
                                        : "Alokasi target hanya tersedia untuk aset yang memiliki kuantitas aktual (gram atau unit)."
                                }}
                            </p>
                            <div
                                v-if="
                                    !selectedAssetUsesManualValue &&
                                    selectedAsset.type !== 'deposit'
                                "
                                class="mt-4 rounded-xl bg-base-50 p-3 text-xs"
                            >
                                Dialokasikan:
                                <b>{{
                                    selectedAsset.type === "rdpu"
                                        ? `${formatQuantity(selectedAsset.allocated_quantity)} unit`
                                        : `${formatQuantity(selectedAsset.allocated_quantity)} gram`
                                }}</b>
                                · Belum dialokasikan:
                                <b>{{
                                    selectedAsset.type === "rdpu"
                                        ? `${formatQuantity(selectedAsset.unallocated_quantity)} unit`
                                        : `${formatQuantity(selectedAsset.unallocated_quantity)} gram`
                                }}</b>
                            </div>
                            <div class="mt-4">
                                <h4 class="text-sm font-semibold">
                                    Riwayat aset
                                </h4>
                                <div
                                    v-for="tx in selectedAsset.transactions ||
                                    []"
                                    :key="tx.id"
                                    class="mt-2 rounded-xl border border-line-200 p-3 text-xs"
                                >
                                    <div class="flex justify-between">
                                        <b
                                            >{{
                                                tx.type === "purchase" ||
                                                tx.type === "subscription"
                                                    ? selectedAsset.type ===
                                                      "gold"
                                                        ? "Pembelian"
                                                        : selectedAsset.type ===
                                                            "deposit"
                                                          ? "Penempatan deposito"
                                                          : "Pembelian RDPU"
                                                    : selectedAsset.type ===
                                                        "gold"
                                                      ? "Penjualan"
                                                      : selectedAsset.type ===
                                                          "deposit"
                                                        ? "Pencairan deposito"
                                                        : "Pencairan RDPU"
                                            }}
                                            · {{ tx.status }} ·
                                            {{
                                                tx.origin === "opening"
                                                    ? "Saldo awal"
                                                    : tx.origin === "historical"
                                                      ? "Impor histori"
                                                      : "Transaksi baru"
                                            }}</b
                                        ><span>{{ tx.transaction_date }}</span>
                                    </div>
                                    <p class="mt-1">
                                        <template
                                            v-if="selectedAsset.type !== 'gold'"
                                        >
                                            {{
                                                tx.origin === "opening"
                                                    ? "Nilai saldo awal"
                                                    : tx.type === "redemption"
                                                      ? "Nominal pencairan"
                                                      : selectedAsset.type ===
                                                          "deposit"
                                                        ? "Nominal penempatan"
                                                        : "Nominal pembelian"
                                            }}
                                            {{ formatRupiah(tx.amount) }}
                                            <span
                                                v-if="
                                                    !selectedAssetUsesManualValue &&
                                                    Number(tx.quantity) > 0
                                                "
                                            >
                                                ·
                                                {{
                                                    formatQuantity(tx.quantity)
                                                }}
                                                unit</span
                                            >
                                            <span
                                                v-if="
                                                    !selectedAssetUsesManualValue &&
                                                    Number(tx.unit_price) > 0
                                                "
                                            >
                                                · NAB
                                                {{
                                                    formatRupiah(tx.unit_price)
                                                }}/unit</span
                                            >
                                        </template>
                                        <template v-else>
                                            {{ formatQuantity(tx.quantity) }}
                                            gram ·
                                            {{ formatRupiah(tx.amount) }}
                                        </template>
                                        <span v-if="tx.fees"
                                            >· biaya
                                            {{ formatRupiah(tx.fees) }}</span
                                        >
                                    </p>
                                    <p
                                        v-if="tx.notes"
                                        class="mt-1 text-ink-500"
                                    >
                                        {{ tx.notes }}
                                    </p>
                                    <div
                                        v-if="tx.status === 'pending'"
                                        class="mt-3 grid gap-2 sm:grid-cols-2"
                                    >
                                        <MoneyInput
                                            v-if="
                                                tx.type === 'redemption' &&
                                                selectedAsset.type === 'gold'
                                            "
                                            v-model="pendingForm.quantity"
                                            min="0.00000001"
                                            step="0.00000001"
                                            :precision="8"
                                            :show-prefix="false"
                                            required
                                            class="rounded-lg border border-line-200 bg-paper-0 px-2 py-1.5"
                                            aria-label="Jumlah gram aktual"
                                            placeholder="Gram dijual"
                                        />
                                        <MoneyInput
                                            v-if="tx.type === 'redemption'"
                                            v-model="pendingForm.amount"
                                            min="0.01"
                                            step="0.01"
                                            class="rounded-lg border border-line-200 bg-paper-0 px-2 py-1.5"
                                            aria-label="Nominal pencairan"
                                            placeholder="Hasil pencairan aktual"
                                        />
                                        <MoneyInput
                                            v-if="
                                                tx.type === 'subscription' &&
                                                selectedAsset.type === 'gold'
                                            "
                                            v-model="pendingForm.quantity"
                                            min="0.00000001"
                                            step="0.00000001"
                                            :precision="8"
                                            :show-prefix="false"
                                            class="rounded-lg border border-line-200 bg-paper-0 px-2 py-1.5"
                                            aria-label="Jumlah gram aktual"
                                            placeholder="Gram aktual"
                                        />
                                        <MoneyInput
                                            v-if="
                                                tx.type === 'subscription' &&
                                                selectedAsset.type === 'rdpu' &&
                                                !selectedAssetUsesManualValue
                                            "
                                            v-model="pendingForm.quantity"
                                            min="0.00000001"
                                            step="0.00000001"
                                            :precision="8"
                                            :show-prefix="false"
                                            required
                                            class="rounded-lg border border-line-200 bg-paper-0 px-2 py-1.5"
                                            aria-label="Unit RDPU aktual"
                                            placeholder="Unit aktual pada bukti transaksi"
                                        />
                                        <MoneyInput
                                            v-if="
                                                tx.type === 'subscription' &&
                                                selectedAsset.type === 'gold'
                                            "
                                            v-model="pendingForm.unit_price"
                                            min="0.00000001"
                                            step="0.00000001"
                                            :precision="8"
                                            class="rounded-lg border border-line-200 bg-paper-0 px-2 py-1.5"
                                            aria-label="Harga emas aktual"
                                            placeholder="Harga per gram"
                                        />
                                        <select
                                            v-if="tx.type === 'redemption'"
                                            v-model="
                                                pendingForm.cash_account_id
                                            "
                                            aria-label="Rekening penerima pencairan"
                                            class="rounded-lg border border-line-200 bg-paper-0 px-2 py-1.5"
                                        >
                                            <option value="">
                                                -- Pilih rekening penerima --
                                            </option>
                                            <option
                                                v-for="account in accountChoices"
                                                :key="account.id"
                                                :value="account.id"
                                            >
                                                {{ account.name }}
                                            </option>
                                        </select>
                                        <template
                                            v-if="
                                                tx.type === 'subscription' &&
                                                !tx.cash_debited
                                            "
                                        >
                                            <select
                                                v-model="
                                                    pendingForm.cash_account_id
                                                "
                                                aria-label="Rekening sumber pembelian"
                                                class="rounded-lg border border-line-200 bg-paper-0 px-2 py-1.5"
                                            >
                                                <option value="">
                                                    -- Pilih rekening sumber --
                                                </option>
                                                <option
                                                    v-for="account in accountChoices"
                                                    :key="account.id"
                                                    :value="account.id"
                                                >
                                                    {{ account.name }} ·
                                                    {{
                                                        formatRupiah(
                                                            account.unallocated_cash,
                                                        )
                                                    }}
                                                </option>
                                            </select>
                                            <label
                                                class="flex items-center gap-2"
                                            >
                                                <input
                                                    v-model="
                                                        pendingForm.cash_debited
                                                    "
                                                    type="checkbox"
                                                />Dana sudah dibayar
                                            </label>
                                        </template>
                                        <button
                                            class="rounded-lg bg-primary-100 px-3 py-1.5 font-semibold text-primary-700 sm:col-span-2"
                                            @click="
                                                transitionAsset(
                                                    tx,
                                                    tx.type === 'redemption'
                                                        ? 'settled'
                                                        : 'confirmed',
                                                )
                                            "
                                        >
                                            {{
                                                tx.type === "redemption"
                                                    ? "Catat pencairan selesai"
                                                    : "Konfirmasi pembelian"
                                            }}
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <details
                                v-if="selectedAsset.audit_history?.length"
                                class="workspace-form-disclosure mt-3"
                            >
                                <summary>
                                    Riwayat yang direkonsiliasi ({{
                                        selectedAsset.audit_history.length
                                    }})
                                </summary>
                                <div
                                    v-for="entry in selectedAsset.audit_history"
                                    :key="entry.id"
                                    class="mt-2 rounded-xl border border-line-200 p-3 text-xs text-ink-500"
                                >
                                    <div class="flex justify-between gap-2">
                                        <b
                                            >{{
                                                entry.origin === "opening"
                                                    ? "Saldo awal"
                                                    : "Transaksi lama"
                                            }}
                                            · digantikan saat rekonsiliasi</b
                                        ><span>{{
                                            entry.transaction_date
                                        }}</span>
                                    </div>
                                    <p class="mt-1">
                                        {{ formatQuantity(entry.quantity) }}
                                        {{
                                            selectedAsset.type === "gold"
                                                ? "gram"
                                                : "unit"
                                        }}
                                        · {{ formatRupiah(entry.amount) }}
                                    </p>
                                </div>
                            </details>
                        </article>
                    </section>
                </div>
                <div
                    v-else
                    class="surface-card p-8 text-center text-sm text-ink-500"
                >
                    Tambahkan aset terlebih dahulu.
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
