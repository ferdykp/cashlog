<!-- resources/js/views/Account.vue -->
<script setup>
import MoneyInput from "@/components/MoneyInput.vue";
import { ref, computed, onMounted } from "vue";
import { storeToRefs } from "pinia";
import { useAccountStore } from "@/stores/account";
import { useNotificationStore } from "@/stores/notification";
import { formatRupiah } from "@/utils/formatters";
import { localDate } from "@/utils/dates";
import { compareDecimal, subtractDecimal } from "@/utils/decimal";
import AnimatedMoney from "@/components/AnimatedMoney.vue";
import AccountCreateModal from "@/views/AccountCreate.vue";
import PageHeader from "@/components/ui/PageHeader.vue";
import EmptyState from "@/components/ui/EmptyState.vue";
import Sheet from "@/components/ui/Sheet.vue";
import WalletCard from "@/components/ui/WalletCard.vue";
import { walletCards } from "@/lib/ui";
import { addDecimal } from "@/utils/decimal";
import {
    Wallet,
    Building2,
    Smartphone,
    CreditCard,
    MoreVertical,
    Plus,
    Pencil,
    Scale,
    Trash2,
    AlertTriangle,
    Loader2,
    X,
    Check,
} from "@lucide/vue";

const accountStore = useAccountStore();
const notifyStore = useNotificationStore();
const { accounts, totalBalance, isLoading } = storeToRefs(accountStore);

const isCreateModalOpen = ref(false);
const activeDropdownId = ref(null);

// State Edit Modal
const isEditModalOpen = ref(false);
const editForm = ref({
    id: null,
    name: "",
    type: "bank",
    provider: "",
    purpose: "operational",
    color: "#08796D",
});
const isUpdating = ref(false);

// State Sesuaikan Saldo
const isAdjustModalOpen = ref(false);
const adjustAccount = ref(null);
const adjustForm = ref({
    target_balance: "",
    date: localDate(),
    note: "",
    idempotency_key: null,
});
const isAdjusting = ref(false);
const adjustDifference = computed(() => {
    if (!adjustAccount.value || adjustForm.value.target_balance === "") {
        return "0.00";
    }
    return subtractDecimal(
        String(adjustForm.value.target_balance),
        String(adjustAccount.value.balance ?? "0"),
    );
});
const adjustDirection = computed(() =>
    compareDecimal(adjustDifference.value, "0.00"),
);

// State Delete Modal
const isDeleteModalOpen = ref(false);
const selectedAccount = ref(null);
const isDeleting = ref(false);

const accountTypes = [
    { id: "bank", label: "Bank", icon: Building2 },
    { id: "ewallet", label: "E-Wallet", icon: Smartphone },
    { id: "cash", label: "Tunai", icon: Wallet },
    { id: "credit_card", label: "Kartu Kredit", icon: CreditCard },
];

const colorSwatches = [
    "#08796D",
    "#6D9B7A",
    "#A97842",
    "#536F83",
    "#B75A4E",
    "#6D7284",
];

onMounted(async () => {
    await accountStore.fetchAccounts();
});

const purposes = [
    { id: "operational", label: "Operasional" },
    { id: "savings", label: "Tabungan" },
];
const cards = computed(() => walletCards(accounts.value.filter((account) => !account.is_archived)));
const cardDebt = computed(() => accounts.value.filter((a) => a.type === "credit_card" && !a.is_archived).reduce((sum, a) => addDecimal(sum, a.credit_used || "0"), "0.00"));
function accountNote(card) {
    const acc = card.account;
    if (acc.type === "credit_card" && acc.credit_limit != null) return `${card.note} · limit ${formatRupiah(acc.credit_limit, 0)}`;
    return card.note;
}

function toggleDropdown(id, event) {
    event.stopPropagation();
    activeDropdownId.value = activeDropdownId.value === id ? null : id;
}

function getAccountIcon(type) {
    if (type === "bank") return Building2;
    if (type === "ewallet") return Smartphone;
    if (type === "credit_card") return CreditCard;
    return Wallet;
}

function getBalanceLabel(type) {
    if (type === "bank") return "SALDO UTAMA";
    if (type === "ewallet") return "SALDO AKTIF";
    if (type === "credit_card") return "SISA LIMIT";
    return "SALDO TERSEDIA";
}

function providerLabel(provider) {
    return (
        {
            bca: "BCA",
            blu: "blu",
            mandiri: "Mandiri",
            seabank: "SeaBank",
            other: "Lainnya",
        }[provider] || ""
    );
}

// Buka Modal Edit
function openEditModal(acc) {
    activeDropdownId.value = null;
    editForm.value = {
        id: acc.id,
        name: acc.name,
        type: acc.type,
        provider: acc.provider || "",
        purpose: acc.purpose || "operational",
        credit_limit: acc.credit_limit || "",
        color: acc.color || "#08796D",
    };
    isEditModalOpen.value = true;
}

// Buka Modal Sesuaikan Saldo
function openAdjustModal(acc) {
    activeDropdownId.value = null;
    adjustAccount.value = acc;
    adjustForm.value = {
        target_balance: acc.balance ?? "0",
        date: localDate(),
        note: "",
        idempotency_key: null,
    };
    isAdjustModalOpen.value = true;
}

async function handleAdjust() {
    if (isAdjusting.value || !adjustAccount.value) return;
    if (adjustForm.value.target_balance === "") return;
    isAdjusting.value = true;
    if (!adjustForm.value.idempotency_key) {
        adjustForm.value.idempotency_key =
            window.crypto?.randomUUID?.() ||
            `${Date.now()}-${Math.random().toString(36).slice(2)}`;
    }
    try {
        const result = await accountStore.adjustBalance(
            adjustAccount.value.id,
            {
                ...adjustForm.value,
                note: adjustForm.value.note.trim() || null,
            },
        );
        notifyStore.notify({
            message: result?.message || "Saldo disesuaikan.",
            type: "success",
        });
        isAdjustModalOpen.value = false;
    } catch (err) {
        notifyStore.notify({
            message: err.response?.data?.message || "Gagal menyesuaikan saldo.",
            type: "error",
        });
    } finally {
        isAdjusting.value = false;
    }
}

// Submit Edit
async function handleUpdate() {
    if (isUpdating.value) return;
    if (!editForm.value.name.trim()) return;
    isUpdating.value = true;
    try {
        const { id, ...payload } = editForm.value;
        if (!payload.provider) payload.provider = null;
        await accountStore.updateAccount(id, payload);
        notifyStore.notify({
            message: "Akun berhasil diperbarui!",
            type: "success",
        });
        isEditModalOpen.value = false;
    } catch (err) {
        notifyStore.notify({
            message: err.response?.data?.message || "Gagal memperbarui akun.",
            type: "error",
        });
    } finally {
        isUpdating.value = false;
    }
}

// Modal Delete
function confirmDelete(acc) {
    activeDropdownId.value = null;
    selectedAccount.value = acc;
    isDeleteModalOpen.value = true;
}

async function handleDelete() {
    if (isDeleting.value) return;
    if (!selectedAccount.value) return;
    isDeleting.value = true;
    try {
        await accountStore.deleteAccount(selectedAccount.value.id);
        notifyStore.notify({
            message: "Sumber dana berhasil dihapus.",
            type: "success",
        });
        isDeleteModalOpen.value = false;
    } catch (err) {
        notifyStore.notify({
            message: err.response?.data?.message || "Gagal menghapus akun.",
            type: "error",
        });
    } finally {
        isDeleting.value = false;
        selectedAccount.value = null;
    }
}
</script>

<template>
    <div class="app-page accounts-page">
        <PageHeader title="Dompet" subtitle="Semua rekening, e-wallet, uang tunai, dan kartu kreditmu.">
            <button type="button" class="btn btn-primary" @click="isCreateModalOpen = true"><Plus aria-hidden="true" />Tambah dompet</button>
        </PageHeader>

        <section class="card card-lg accounts-hero" aria-label="Ringkasan dompet">
            <div class="stat">
                <span class="stat-label">Uang siap pakai</span>
                <span class="stat-value is-xl money"><AnimatedMoney :value="totalBalance" /></span>
            </div>
            <div class="accounts-hero-parts">
                <div class="stat"><span class="stat-label">Dompet aktif</span><span class="stat-value">{{ cards.length }}</span></div>
                <div v-if="compareDecimal(cardDebt, '0.00') > 0" class="stat"><span class="stat-label">Utang kartu</span><span class="stat-value money money-neg">−{{ formatRupiah(cardDebt, 0) }}</span></div>
            </div>
        </section>

        <div v-if="isLoading" class="accounts-grid">
            <div v-for="i in 3" :key="i" class="skeleton-block" style="height: 172px; border-radius: 26px" />
        </div>

        <div v-else-if="!cards.length" class="card card-lg">
            <EmptyState art="wallet" title="Belum ada dompet" text="Tambahin rekening, e-wallet, atau uang tunai biar saldonya kelihatan di sini.">
                <button type="button" class="btn btn-primary btn-sm" @click="isCreateModalOpen = true"><Plus aria-hidden="true" />Tambah dompet pertama</button>
            </EmptyState>
        </div>

        <ul v-else class="accounts-grid stagger">
            <li v-for="card in cards" :key="card.key" class="account-item">
                <WalletCard :type="card.type" :type-label="card.typeLabel" :name="card.name" :value="card.value" :note="accountNote(card)" :wallet-style="card.style" :position="providerLabel(card.account.provider)" />
                <div class="account-actions">
                    <button type="button" class="btn btn-ghost btn-sm" @click="openEditModal(card.account)"><Pencil aria-hidden="true" />Ubah</button>
                    <button type="button" class="btn btn-ghost btn-sm" @click="openAdjustModal(card.account)"><Scale aria-hidden="true" />Sesuaikan saldo</button>
                    <button type="button" class="icon-btn is-sm is-danger ml-auto" :aria-label="`Hapus ${card.account.name}`" @click="confirmDelete(card.account)"><Trash2 aria-hidden="true" /></button>
                </div>
            </li>
            <li>
                <button type="button" class="account-add" @click="isCreateModalOpen = true">
                    <span class="icon-btn is-accent" aria-hidden="true"><Plus /></span>
                    <b>Tambah dompet</b>
                    <span class="text-xs text-muted">Bank, e-wallet, tunai, atau kartu kredit</span>
                </button>
            </li>
        </ul>

        <Sheet :open="isCreateModalOpen" title="Tambah dompet" subtitle="Saldo awal langsung dihitung di Total hartamu." width="560px" @close="isCreateModalOpen = false">
            <AccountCreateModal
                @close="isCreateModalOpen = false"
                @created="
                    isCreateModalOpen = false;
                    accountStore.fetchAccounts();
                "
            />
        </Sheet>

        <Sheet :open="isEditModalOpen" title="Ubah dompet" @close="isEditModalOpen = false">
            <form id="account-edit-form" class="flex flex-col gap-4" @submit.prevent="handleUpdate">
                <label class="field"><span>Nama</span><input v-model="editForm.name" type="text" required aria-label="Nama akun" placeholder="Contoh: BCA Utama" /></label>
                <label v-if="editForm.type === 'credit_card'" class="field">
                    <span>Limit kartu</span>
                    <MoneyInput v-model="editForm.credit_limit" aria-label="Limit kartu kredit" placeholder="10.000.000" class="money" />
                    <span class="field-hint">Dipakai buat hitung utang kartu di Total hartamu.</span>
                </label>
                <div v-if="editForm.type !== 'credit_card'" class="field">
                    <span>Fungsinya</span>
                    <div class="seg" role="group" aria-label="Fungsi akun">
                        <button v-for="item in purposes" :key="item.id" type="button" class="seg-item" :aria-pressed="editForm.purpose === item.id" @click="editForm.purpose = item.id">{{ item.label }}</button>
                    </div>
                    <span class="field-hint">Tabungan gak dihitung sebagai uang jajan harian.</span>
                </div>
                <label v-if="editForm.type !== 'cash'" class="field">
                    <span>Bank / penyedia (opsional)</span>
                    <select v-model="editForm.provider">
                        <option value="">Belum dipilih</option>
                        <option value="bca">BCA</option>
                        <option value="blu">blu</option>
                        <option value="mandiri">Mandiri</option>
                        <option value="seabank">SeaBank</option>
                        <option value="other">Lainnya</option>
                    </select>
                </label>
                <div class="field">
                    <span>Warna penanda</span>
                    <div class="flex flex-wrap gap-2">
                        <button v-for="color in colorSwatches" :key="color" type="button" class="swatch" :style="{ background: color }" :aria-label="`Warna ${color}`" :aria-pressed="editForm.color === color" @click="editForm.color = color">
                            <Check v-if="editForm.color === color" aria-hidden="true" />
                        </button>
                    </div>
                </div>
                <p class="notice"><Scale aria-hidden="true" />Saldo gak diubah di sini. Pakai “Sesuaikan saldo” biar selisihnya tercatat di Aktivitas.</p>
            </form>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="isEditModalOpen = false">Batal</button>
                <button type="submit" form="account-edit-form" class="btn btn-primary" :disabled="isUpdating"><Loader2 v-if="isUpdating" class="animate-spin" aria-hidden="true" />Simpan</button>
            </template>
        </Sheet>

        <Sheet :open="isAdjustModalOpen" title="Sesuaikan saldo" :subtitle="adjustAccount ? `${adjustAccount.name} sekarang ${formatRupiah(adjustAccount.balance ?? 0, 0)}` : ''" @close="isAdjustModalOpen = false">
            <form id="account-adjust-form" class="flex flex-col gap-4" @submit.prevent="handleAdjust">
                <label class="field" for="adjust-target-balance">
                    <span>Saldo sebenarnya</span>
                    <MoneyInput id="adjust-target-balance" v-model="adjustForm.target_balance" allow-negative aria-label="Saldo sebenarnya" required class="money" />
                    <span class="text-xs font-medium" :class="adjustDirection > 0 ? 'text-pos' : adjustDirection < 0 ? 'text-neg' : 'text-muted'">
                        <template v-if="adjustDirection === 0">Belum ada selisih.</template>
                        <template v-else>Selisih {{ adjustDirection > 0 ? "+" : "−" }}{{ formatRupiah(adjustDirection > 0 ? adjustDifference : subtractDecimal("0", adjustDifference), 0) }}</template>
                    </span>
                </label>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <label class="field" for="adjust-date"><span>Tanggal</span><input id="adjust-date" v-model="adjustForm.date" type="date" :max="localDate()" required /></label>
                    <label class="field" for="adjust-note"><span>Catatan (opsional)</span><input id="adjust-note" v-model="adjustForm.note" type="text" maxlength="500" placeholder="Selisih kas" /></label>
                </div>
                <p class="field-hint">Selisihnya dicatat sebagai penyesuaian, gak masuk laporan pemasukan atau pengeluaran.</p>
            </form>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="isAdjustModalOpen = false">Batal</button>
                <button type="submit" form="account-adjust-form" class="btn btn-primary" :disabled="isAdjusting || adjustDirection === 0"><Loader2 v-if="isAdjusting" class="animate-spin" aria-hidden="true" />Simpan penyesuaian</button>
            </template>
        </Sheet>

        <Sheet :open="isDeleteModalOpen" title="Hapus dompet ini?" @close="isDeleteModalOpen = false">
            <p class="text-sm text-muted"><b class="text-ink">{{ selectedAccount?.name }}</b> bakal dihapus permanen.</p>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="isDeleteModalOpen = false">Gak jadi</button>
                <button type="button" class="btn btn-danger" :disabled="isDeleting" @click="handleDelete"><Loader2 v-if="isDeleting" class="animate-spin" aria-hidden="true" />{{ isDeleting ? "Menghapus…" : "Ya, hapus" }}</button>
            </template>
        </Sheet>
    </div>
</template>

<style scoped>
.accounts-hero { display: grid; gap: 18px; }
@media (min-width: 768px) { .accounts-hero { grid-template-columns: 1fr auto; align-items: end; } }
.accounts-hero-parts { display: flex; gap: 28px; flex-wrap: wrap; }
.accounts-grid { display: grid; gap: 16px; margin: 0; padding: 0; list-style: none; }
@media (min-width: 720px) { .accounts-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (min-width: 1180px) { .accounts-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
.account-item { display: flex; flex-direction: column; gap: 6px; }
.account-item :deep(.wallet-card) { min-height: 172px; }
.account-actions { display: flex; align-items: center; gap: 4px; }
.account-add { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; width: 100%; min-height: 172px; border: 1.5px dashed var(--line-strong); border-radius: 26px; background: transparent; color: var(--ink); cursor: pointer; transition: border-color 160ms var(--ease), background-color 160ms var(--ease); }
.account-add:hover { border-color: var(--accent); background: var(--accent-soft); }
</style>
