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
    <div
        class="app-page page-shell space-y-8 font-body"
        @click="activeDropdownId = null"
    >
        <!-- Header Halaman -->
        <div
            class="flex flex-col sm:flex-row sm:items-center justify-between gap-4"
        >
            <div>
                <h1
                    class="font-display text-2xl md:text-3xl font-bold text-ink-900"
                >
                    Dompet
                </h1>
                <p class="text-ink-600 text-sm mt-1">
                    Kelola semua dompet dan rekening bank Anda dalam satu
                    tempat.
                </p>
            </div>

            <div class="text-left sm:text-right">
                <span
                    class="text-[11px] font-bold text-ink-300 uppercase tracking-wider block"
                >
                    TOTAL KAS
                </span>
                <span
                    class="font-mono-money font-extrabold text-2xl md:text-3xl text-violet-600"
                >
                    <AnimatedMoney :value="totalBalance" />
                </span>
            </div>
        </div>

        <!-- Grid Kartu Akun -->
        <div
            class="account-card-grid grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6"
        >
            <template v-if="isLoading">
                <div
                    v-for="i in 3"
                    :key="i"
                    class="h-44 bg-paper-0 border border-line-200 rounded-3xl p-6 space-y-4 skeleton-surface"
                >
                    <div class="flex items-center justify-between">
                        <div class="w-10 h-10 rounded-2xl bg-base-100"></div>
                        <div class="w-4 h-4 bg-base-100 rounded"></div>
                    </div>
                    <div class="space-y-2 pt-4">
                        <div class="w-20 h-3 bg-base-100 rounded"></div>
                        <div class="w-32 h-6 bg-base-100 rounded"></div>
                    </div>
                </div>
            </template>

            <template v-else>
                <!-- Card Akun dengan Aksen Warna Menyatu & Hover Mulus -->
                <div
                    v-for="acc in accounts"
                    :key="acc.id"
                    class="wallet-card bg-paper-0 border border-line-200 rounded-3xl pt-7 pb-6 px-6 shadow-soft transition-all duration-300 relative flex flex-col justify-between h-44 group"
                    :style="{ '--wallet-accent': acc.color || '#08796D' }"
                >
                    <!-- Header Kartu -->
                    <div
                        class="wallet-card-content flex items-start justify-between"
                    >
                        <div class="flex items-center gap-3">
                            <div
                                class="wallet-card-emblem w-11 h-11 rounded-2xl flex items-center justify-center shrink-0 shadow-soft group-hover:scale-105 transition-transform"
                                :style="{
                                    backgroundColor: `${acc.color || '#08796D'}18`,
                                    color: acc.color || '#08796D',
                                }"
                            >
                                <component
                                    :is="getAccountIcon(acc.type)"
                                    class="w-5 h-5 stroke-[2.2]"
                                />
                            </div>
                            <div>
                                <h3
                                    class="font-display font-bold text-base text-ink-900 group-hover:text-violet-600 transition-colors"
                                >
                                    {{ acc.name }}
                                </h3>
                                <span
                                    v-if="acc.type !== 'credit_card'"
                                    class="account-purpose-badge"
                                    :class="
                                        acc.purpose === 'savings'
                                            ? 'is-savings'
                                            : 'is-operational'
                                    "
                                >
                                    {{
                                        acc.purpose === "savings"
                                            ? "Tabungan"
                                            : "Operasional"
                                    }}
                                </span>
                                <span
                                    class="text-xs text-ink-600 capitalize font-medium"
                                >
                                    {{ acc.type
                                    }}<span v-if="providerLabel(acc.provider)">
                                        ·
                                        {{ providerLabel(acc.provider) }}</span
                                    >
                                </span>
                            </div>
                        </div>

                        <!-- Action Menu Dropdown (Rombak Total v2.0) -->
                        <div class="relative">
                            <!-- Trigger Button -->
                            <button
                                type="button"
                                @click="toggleDropdown(acc.id, $event)"
                                class="w-8 h-8 flex items-center justify-center text-ink-400 hover:text-ink-900 rounded-full hover:bg-base-100/80 active:scale-95 transition-all duration-150 cursor-pointer"
                                :class="{
                                    'bg-base-100 text-ink-900 ring-2 ring-violet-500/20':
                                        activeDropdownId === acc.id,
                                }"
                            >
                                <MoreVertical class="w-4 h-4" />
                            </button>

                            <!-- Floating Menu Container -->
                            <div
                                v-if="activeDropdownId === acc.id"
                                class="wallet-action-menu absolute right-0 top-10 w-40 bg-paper-0 border border-line-200 rounded-xl shadow-card p-1.5 z-40 space-y-0.5 animate-in fade-in zoom-in-95 duration-150 origin-top-right"
                            >
                                <!-- Option: Edit -->
                                <button
                                    type="button"
                                    @click.stop="openEditModal(acc)"
                                    class="w-full px-3 py-2 text-left text-xs font-semibold text-ink-800 hover:text-violet-600 hover:bg-violet-50/80 rounded-xl flex items-center gap-2.5 transition-colors cursor-pointer group"
                                >
                                    <div
                                        class="w-6 h-6 rounded-lg bg-base-100 group-hover:bg-violet-100 text-ink-600 group-hover:text-violet-600 flex items-center justify-center transition-colors"
                                    >
                                        <Pencil class="w-3.5 h-3.5" />
                                    </div>
                                    <span>Edit Akun</span>
                                </button>

                                <!-- Option: Sesuaikan saldo -->
                                <button
                                    type="button"
                                    @click.stop="openAdjustModal(acc)"
                                    class="w-full px-3 py-2 text-left text-xs font-semibold text-ink-800 hover:text-violet-600 hover:bg-violet-50/80 rounded-xl flex items-center gap-2.5 transition-colors cursor-pointer group"
                                >
                                    <div
                                        class="w-6 h-6 rounded-lg bg-base-100 group-hover:bg-violet-100 text-ink-600 group-hover:text-violet-600 flex items-center justify-center transition-colors"
                                    >
                                        <Scale class="w-3.5 h-3.5" />
                                    </div>
                                    <span>Sesuaikan Saldo</span>
                                </button>

                                <!-- Option: Delete -->
                                <button
                                    type="button"
                                    @click.stop="confirmDelete(acc)"
                                    class="w-full px-3 py-2 text-left text-xs font-semibold text-expense-600 hover:text-expense-700 hover:bg-expense-50 rounded-xl flex items-center gap-2.5 transition-colors cursor-pointer group"
                                >
                                    <div
                                        class="w-6 h-6 rounded-lg bg-expense-100/60 group-hover:bg-expense-100 text-expense-600 flex items-center justify-center transition-colors"
                                    >
                                        <Trash2 class="w-3.5 h-3.5" />
                                    </div>
                                    <span>Hapus Akun</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <span class="wallet-contactless" aria-hidden="true"
                        ><i></i><i></i><i></i
                    ></span>
                    <span class="wallet-payment-chip" aria-hidden="true"
                        ><i></i><i></i><i></i><i></i
                    ></span>

                    <!-- Saldo Kartu -->
                    <div
                        class="wallet-card-content wallet-card-balance space-y-1"
                    >
                        <span
                            class="text-[10px] font-bold text-ink-300 uppercase tracking-wider block"
                        >
                            {{ getBalanceLabel(acc.type) }}
                        </span>
                        <div
                            class="font-mono-money font-extrabold text-xl md:text-2xl text-ink-900 group-hover:text-violet-600 transition-colors"
                        >
                            <AnimatedMoney :value="acc.balance" />
                        </div>
                        <span
                            v-if="acc.type === 'credit_card' && acc.credit_used !== null"
                            class="text-[11px] text-ink-500 block"
                        >
                            Terpakai {{ formatRupiah(acc.credit_used) }} dari
                            limit {{ formatRupiah(acc.credit_limit) }}
                        </span>
                    </div>
                </div>

                <!-- Dashed Card Tambah Akun -->
                <button
                    type="button"
                    @click="isCreateModalOpen = true"
                    class="wallet-add-card h-44 border-2 border-dashed border-line-300 hover:border-violet-600 bg-base-50/50 hover:bg-violet-50/30 rounded-3xl p-6 flex flex-col items-center justify-center gap-3 transition-all duration-300 cursor-pointer group btn-bounce"
                >
                    <div
                        class="w-12 h-12 rounded-full bg-paper-0 border border-line-200 group-hover:border-violet-200 group-hover:bg-violet-600 group-hover:text-white flex items-center justify-center text-ink-600 shadow-soft transition-all duration-300"
                    >
                        <Plus class="w-5 h-5 stroke-[2.5]" />
                    </div>
                    <span
                        class="font-display font-bold text-sm text-ink-900 group-hover:text-violet-600 transition-colors"
                    >
                        Tambah Akun Baru
                    </span>
                </button>
            </template>
        </div>

        <!-- Modal Form Tambah Akun Baru -->
        <div
            v-if="isCreateModalOpen"
            v-dialog="
                () => {
                    isCreateModalOpen = false;
                }
            "
            class="dialog-backdrop fixed inset-0 z-50 bg-ink-900/40 backdrop-blur-sm flex items-center justify-center p-4"
        >
            <div class="w-full max-w-lg">
                <AccountCreateModal
                    @close="isCreateModalOpen = false"
                    @created="
                        isCreateModalOpen = false;
                        accountStore.fetchAccounts();
                    "
                />
            </div>
        </div>

        <!-- Modal Form Edit Akun -->
        <div
            v-if="isEditModalOpen"
            v-dialog="
                () => {
                    isEditModalOpen = false;
                }
            "
            class="dialog-backdrop fixed inset-0 z-50 bg-ink-900/40 backdrop-blur-sm flex items-center justify-center p-4"
        >
            <div
                class="w-full max-w-lg bg-paper-0 border border-line-200 rounded-3xl shadow-card overflow-hidden"
            >
                <div
                    class="px-6 py-5 border-b border-line-200 flex items-center justify-between"
                >
                    <h2 class="font-display font-bold text-lg text-ink-900">
                        Edit Akun
                    </h2>
                    <button
                        @click="isEditModalOpen = false"
                        class="p-1 text-ink-600 hover:text-ink-900 rounded-full hover:bg-base-50 cursor-pointer"
                        aria-label="Tutup dialog"
                    >
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <form @submit.prevent="handleUpdate" class="p-6 space-y-5">
                    <div class="space-y-2">
                        <label
                            class="block text-[11px] font-bold text-ink-300 uppercase tracking-wider"
                            >NAMA AKUN</label
                        >
                        <input
                            v-model="editForm.name"
                            type="text"
                            required
                            aria-label="Nama akun"
                            placeholder="Contoh: BCA Utama"
                            class="w-full px-4 h-12 border border-line-200 rounded-xl bg-paper-0 focus:border-violet-600 focus:outline-none text-sm font-medium text-ink-900"
                        />
                    </div>

                    <label
                        v-if="editForm.type === 'credit_card'"
                        class="block space-y-2"
                    >
                        <span
                            class="block text-[11px] font-bold text-ink-300 uppercase tracking-wider"
                            >LIMIT KARTU</span
                        >
                        <MoneyInput
                            v-model="editForm.credit_limit"
                            aria-label="Limit kartu kredit"
                            placeholder="10.000.000"
                            class="w-full px-4 h-12 border border-line-200 rounded-xl bg-paper-0 text-sm font-medium text-ink-900"
                        />
                        <span class="block text-xs text-ink-500"
                            >Dipakai untuk menghitung utang kartu di kekayaan
                            bersih.</span
                        >
                    </label>
                    <div
                        v-if="editForm.type !== 'credit_card'"
                        class="space-y-3"
                    >
                        <label
                            class="block text-[11px] font-bold text-ink-300 uppercase tracking-wider"
                            >FUNGSI AKUN</label
                        >
                        <div class="grid grid-cols-2 gap-2">
                            <button
                                v-for="item in [
                                    { id: 'operational', label: 'Operasional' },
                                    { id: 'savings', label: 'Tabungan' },
                                ]"
                                :key="item.id"
                                type="button"
                                class="rounded-xl border px-3 py-3 text-sm font-semibold transition-colors"
                                :class="
                                    editForm.purpose === item.id
                                        ? 'border-primary-600 bg-primary-100 text-primary-700'
                                        : 'border-line-200 bg-paper-0 text-ink-600'
                                "
                                :aria-pressed="editForm.purpose === item.id"
                                @click="editForm.purpose = item.id"
                            >
                                {{ item.label }}
                            </button>
                        </div>
                        <p class="text-xs text-ink-500">
                            Tabungan tidak dihitung sebagai kas harian yang
                            tersedia.
                        </p>
                    </div>

                    <div v-if="editForm.type !== 'cash'" class="space-y-2">
                        <label
                            class="block text-[11px] font-bold text-ink-300 uppercase tracking-wider"
                        >
                            BANK / PENYEDIA
                            <span class="normal-case font-medium"
                                >(opsional)</span
                            >
                        </label>
                        <select
                            v-model="editForm.provider"
                            class="w-full px-4 h-12 border border-line-200 rounded-xl bg-paper-0 focus:border-violet-600 focus:outline-none text-sm font-medium text-ink-900"
                        >
                            <option value="">Belum dipilih</option>
                            <option value="bca">BCA</option>
                            <option value="blu">blu</option>
                            <option value="mandiri">Mandiri</option>
                            <option value="seabank">SeaBank</option>
                            <option value="other">Lainnya</option>
                        </select>
                    </div>

                    <p class="text-xs text-ink-500">
                        Saldo tidak diubah di sini. Pakai menu
                        <span class="font-semibold text-ink-700"
                            >Sesuaikan Saldo</span
                        >
                        agar selisihnya tercatat di Aktivitas.
                    </p>

                    <div class="space-y-3">
                        <label
                            class="block text-[11px] font-bold text-ink-300 uppercase tracking-wider"
                            >WARNA KARTU</label
                        >
                        <div class="flex items-center gap-3">
                            <button
                                v-for="color in colorSwatches"
                                :key="color"
                                type="button"
                                @click="editForm.color = color"
                                class="w-8 h-8 rounded-full flex items-center justify-center cursor-pointer"
                                :style="{ backgroundColor: color }"
                            >
                                <Check
                                    v-if="editForm.color === color"
                                    class="w-4 h-4 text-white"
                                />
                            </button>
                        </div>
                    </div>

                    <div class="pt-2 flex gap-3">
                        <button
                            type="button"
                            @click="isEditModalOpen = false"
                            class="flex-1 h-12 bg-base-50 text-ink-600 font-bold text-sm rounded-2xl cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="isUpdating"
                            class="flex-1 h-12 bg-violet-600 text-white font-bold text-sm rounded-2xl shadow-violet flex items-center justify-center gap-2 cursor-pointer disabled:opacity-50"
                        >
                            <Loader2
                                v-if="isUpdating"
                                class="w-4 h-4 animate-spin"
                            />
                            <span>Simpan Perubahan</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal Sesuaikan Saldo -->
        <div
            v-if="isAdjustModalOpen"
            v-dialog="
                () => {
                    isAdjustModalOpen = false;
                }
            "
            class="dialog-backdrop fixed inset-0 z-50 bg-ink-900/40 backdrop-blur-sm flex items-center justify-center p-4"
        >
            <div
                class="w-full max-w-lg bg-paper-0 border border-line-200 rounded-3xl shadow-card overflow-hidden"
            >
                <div
                    class="px-6 py-5 border-b border-line-200 flex items-center justify-between"
                >
                    <h2 class="font-display font-bold text-lg text-ink-900">
                        Sesuaikan Saldo
                    </h2>
                    <button
                        @click="isAdjustModalOpen = false"
                        class="p-1 text-ink-600 hover:text-ink-900 rounded-full hover:bg-base-50 cursor-pointer"
                        aria-label="Tutup dialog"
                    >
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <form @submit.prevent="handleAdjust" class="p-6 space-y-5">
                    <p class="text-sm text-ink-600">
                        Saldo
                        <span class="font-semibold text-ink-900">{{
                            adjustAccount?.name
                        }}</span>
                        saat ini
                        <span
                            class="font-mono-money font-semibold text-ink-900"
                            >{{
                                formatRupiah(adjustAccount?.balance ?? 0)
                            }}</span
                        >. Selisihnya akan dicatat sebagai transaksi penyesuaian
                        dan tidak dihitung di laporan pemasukan atau
                        pengeluaran.
                    </p>

                    <div class="space-y-2">
                        <label
                            for="adjust-target-balance"
                            class="block text-[11px] font-bold text-ink-300 uppercase tracking-wider"
                            >SALDO SEBENARNYA</label
                        >
                        <MoneyInput
                            id="adjust-target-balance"
                            allow-negative
                            aria-label="Saldo sebenarnya"
                            v-model="adjustForm.target_balance"
                            required
                            class="w-full px-4 h-12 border border-line-200 rounded-xl bg-paper-0 focus:border-violet-600 focus:outline-none text-sm font-medium text-ink-900"
                        />
                        <p
                            class="text-xs font-semibold"
                            :class="
                                adjustDirection > 0
                                    ? 'text-violet-600'
                                    : adjustDirection < 0
                                      ? 'text-rose-500'
                                      : 'text-ink-500'
                            "
                        >
                            <template v-if="adjustDirection === 0"
                                >Tidak ada selisih.</template
                            >
                            <template v-else
                                >Selisih
                                {{ adjustDirection > 0 ? "+" : "−" }}
                                {{
                                    formatRupiah(
                                        adjustDirection > 0
                                            ? adjustDifference
                                            : subtractDecimal(
                                                  "0",
                                                  adjustDifference,
                                              ),
                                    )
                                }}</template
                            >
                        </p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="space-y-2">
                            <label
                                for="adjust-date"
                                class="block text-[11px] font-bold text-ink-300 uppercase tracking-wider"
                                >TANGGAL</label
                            >
                            <input
                                id="adjust-date"
                                v-model="adjustForm.date"
                                type="date"
                                :max="localDate()"
                                required
                                class="w-full px-4 h-12 border border-line-200 rounded-xl bg-paper-0 focus:border-violet-600 focus:outline-none text-sm font-medium text-ink-900"
                            />
                        </div>
                        <div class="space-y-2">
                            <label
                                for="adjust-note"
                                class="block text-[11px] font-bold text-ink-300 uppercase tracking-wider"
                                >CATATAN
                                <span class="normal-case font-medium"
                                    >(opsional)</span
                                ></label
                            >
                            <input
                                id="adjust-note"
                                v-model="adjustForm.note"
                                type="text"
                                maxlength="500"
                                placeholder="Contoh: selisih kas"
                                class="w-full px-4 h-12 border border-line-200 rounded-xl bg-paper-0 focus:border-violet-600 focus:outline-none text-sm font-medium text-ink-900"
                            />
                        </div>
                    </div>

                    <div class="pt-2 flex gap-3">
                        <button
                            type="button"
                            @click="isAdjustModalOpen = false"
                            class="flex-1 h-12 bg-base-50 text-ink-600 font-bold text-sm rounded-2xl cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="isAdjusting || adjustDirection === 0"
                            class="flex-1 h-12 bg-violet-600 text-white font-bold text-sm rounded-2xl shadow-violet flex items-center justify-center gap-2 cursor-pointer disabled:opacity-50"
                        >
                            <Loader2
                                v-if="isAdjusting"
                                class="w-4 h-4 animate-spin"
                            />
                            <span>Simpan Penyesuaian</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal Konfirmasi Hapus -->
        <div
            v-if="isDeleteModalOpen"
            v-dialog="
                () => {
                    isDeleteModalOpen = false;
                }
            "
            class="dialog-backdrop fixed inset-0 z-50 bg-ink-900/40 backdrop-blur-sm flex items-center justify-center p-4"
        >
            <div
                class="w-full max-w-md bg-paper-0 border border-line-200 rounded-3xl p-6 shadow-card space-y-4 text-center"
            >
                <div
                    class="w-12 h-12 rounded-full bg-expense-100 text-expense-600 flex items-center justify-center mx-auto"
                >
                    <AlertTriangle class="w-6 h-6" />
                </div>
                <div>
                    <h3 class="font-display font-bold text-lg text-ink-900">
                        Hapus Sumber Dana?
                    </h3>
                    <p class="text-xs text-ink-600 mt-1">
                        Akun
                        <span class="font-bold text-ink-900">{{
                            selectedAccount?.name
                        }}</span>
                        akan dihapus permanen.
                    </p>
                </div>
                <div class="grid grid-cols-2 gap-3 pt-2">
                    <button
                        @click="isDeleteModalOpen = false"
                        class="py-2.5 bg-base-50 text-ink-600 font-semibold text-xs rounded-xl hover:bg-base-100 transition-colors cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        @click="handleDelete"
                        :disabled="isDeleting"
                        class="py-2.5 bg-expense-600 text-white font-semibold text-xs rounded-xl shadow-soft hover:bg-expense-700 transition-colors flex items-center justify-center gap-1.5 cursor-pointer disabled:opacity-50"
                    >
                        <Loader2
                            v-if="isDeleting"
                            class="w-4 h-4 animate-spin"
                        />
                        <span>{{
                            isDeleting ? "Merapikan..." : "Ya, Hapus"
                        }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
