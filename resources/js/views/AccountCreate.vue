<!-- resources/js/views/AccountCreate.vue -->
<script setup>
import { ref, computed } from "vue";
import { useRouter } from "vue-router";
import { useAccountStore } from "@/stores/account";
import { useNotificationStore } from "@/stores/notification";
import MoneyInput from "@/components/MoneyInput.vue";
import {
    X,
    Wallet,
    Building2,
    Smartphone,
    CreditCard,
    Check,
    Loader2,
} from "@lucide/vue";

// Define Emits untuk penanganan saat digunakan sebagai Modal
const emit = defineEmits(["close", "created"]);

const router = useRouter();
const accountStore = useAccountStore();
const notifyStore = useNotificationStore();

const isLoading = ref(false);

// Form State
const form = ref({
    name: "",
    type: "bank", // 'cash' | 'bank' | 'ewallet' | 'credit_card'
    provider: "",
    purpose: "operational",
    balance: 0,
    credit_limit: "",
    color: "#08796D",
    icon: "building-bank",
});

// Pilihan Jenis Akun
const accountTypes = [
    { id: "bank", label: "Bank", icon: Building2 },
    { id: "ewallet", label: "E-wallet", icon: Smartphone },
    { id: "cash", label: "Tunai", icon: Wallet },
    { id: "credit_card", label: "Kartu", icon: CreditCard },
];

// Swatch Warna Cepat
const colorSwatches = [
    "#08796D",
    "#6D9B7A",
    "#A97842",
    "#536F83",
    "#B75A4E",
    "#6D7284",
];

const purposes = [
    { id: "operational", label: "Operasional" },
    { id: "savings", label: "Tabungan" },
];

function selectAccountType(type) {
    form.value.type = type;
    if (type === "cash") form.value.provider = "";
    if (type === "credit_card") form.value.purpose = "operational";
}

// Formatter Tampilan Input Nominal
const formattedBalance = computed({
    get: () => (form.value.balance ? form.value.balance : ""),
    set(newValue) {
        form.value.balance = newValue ? String(newValue) : "0";
    },
});

function handleClose() {
    emit("close");
    // Jika dibuka sebagai halaman langsung, lakukan navigasi back
    //   if (window.history.state?.back) {
    //     router.back();
    //   } else {
    //     router.push("/accounts");
    //   }
}

async function handleSubmit() {
    if (isLoading.value) return;
    if (!form.value.name.trim()) {
        notifyStore.notify({
            message: "Nama dompet wajib diisi.",
            type: "error",
        });
        return;
    }

    isLoading.value = true;
    try {
        await accountStore.addAccount(form.value);

        notifyStore.notify({
            message: "Sumber dana berhasil ditambahkan!",
            type: "success",
        });

        emit("created");
        emit("close");

        // Redirect ke daftar akun
        router.push("/accounts");
    } catch (err) {
        notifyStore.notify({
            message: err.response?.data?.message || "Gagal membuat dompet.",
            type: "error",
        });
    } finally {
        isLoading.value = false;
    }
}
</script>

<template>
    <form class="account-create flex flex-col gap-5" @submit.prevent="handleSubmit">
        <div class="field">
            <span>Jenisnya</span>
            <div class="account-type-grid" role="group" aria-label="Jenis dompet">
                <button v-for="item in accountTypes" :key="item.id" type="button" class="account-type" :aria-pressed="form.type === item.id" @click="selectAccountType(item.id)">
                    <component :is="item.icon" aria-hidden="true" />
                    <span>{{ item.label }}</span>
                </button>
            </div>
        </div>

        <label class="field">
            <span>Namanya</span>
            <input v-model="form.name" type="text" required placeholder="BCA Utama, GoPay, Dompet…" />
        </label>

        <div class="composer-amount account-create-amount">
            <span class="field-label">{{ form.type === "credit_card" ? "Sisa limit sekarang" : "Saldo sekarang" }}</span>
            <div class="flex items-baseline gap-2">
                <span class="composer-rp">Rp</span>
                <MoneyInput v-model="formattedBalance" :show-prefix="false" aria-label="Saldo awal" placeholder="0" class="composer-amount-input" />
            </div>
        </div>

        <label v-if="form.type === 'credit_card'" class="field">
            <span>Limit kartu</span>
            <MoneyInput v-model="form.credit_limit" aria-label="Limit kartu kredit" placeholder="10.000.000" class="money" />
            <span class="field-hint">Limit dikurangi sisa limit dihitung sebagai utang di Total hartamu.</span>
        </label>

        <div v-if="form.type !== 'credit_card'" class="field">
            <span>Fungsinya</span>
            <div class="seg" role="group" aria-label="Fungsi akun">
                <button v-for="item in purposes" :key="item.id" type="button" class="seg-item" :aria-pressed="form.purpose === item.id" @click="form.purpose = item.id">{{ item.label }}</button>
            </div>
            <span class="field-hint">Tabungan dipisah dari uang jajan harian.</span>
        </div>

        <label v-if="form.type !== 'cash'" class="field">
            <span>Bank / penyedia (opsional)</span>
            <select v-model="form.provider">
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
            <div class="flex flex-wrap items-center gap-2">
                <button v-for="color in colorSwatches" :key="color" type="button" class="swatch" :style="{ background: color }" :aria-label="`Warna ${color}`" :aria-pressed="form.color === color" @click="form.color = color">
                    <Check v-if="form.color === color" aria-hidden="true" />
                </button>
                <label class="swatch is-custom" title="Warna lain">
                    <input v-model="form.color" type="color" aria-label="Pilih warna kustom" />
                    <span aria-hidden="true">+</span>
                </label>
            </div>
        </div>

        <div class="flex gap-2 pt-1">
            <button type="button" class="btn btn-secondary flex-1" @click="handleClose">Batal</button>
            <button type="submit" class="btn btn-primary flex-1" :disabled="isLoading"><Loader2 v-if="isLoading" class="animate-spin" aria-hidden="true" />{{ isLoading ? "Menyimpan…" : "Simpan dompet" }}</button>
        </div>
    </form>
</template>

<style scoped>
.account-type-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; }
.account-type { display: flex; flex-direction: column; align-items: center; gap: 6px; padding: 12px 4px; border: 1px solid var(--line); border-radius: 16px; background: var(--surface-2); color: var(--ink-2); font-size: 12px; font-weight: 500; cursor: pointer; transition: border-color 160ms var(--ease), background-color 160ms var(--ease), transform 160ms var(--ease); }
.account-type svg { width: 20px; height: 20px; }
.account-type:active { transform: scale(0.96); }
.account-type[aria-pressed="true"] { border-color: var(--accent); background: var(--accent-soft); color: var(--ink); }
.account-create-amount { padding: 14px 16px; border-radius: 18px; background: var(--surface-2); }
.swatch.is-custom { position: relative; display: grid; place-items: center; border: 1px dashed var(--line-strong); background: transparent !important; color: var(--muted); cursor: pointer; overflow: hidden; }
.swatch.is-custom input { position: absolute; inset: 0; opacity: 0; cursor: pointer; }
</style>
