<script setup>
import { computed, onMounted, ref } from "vue";
import { storeToRefs } from "pinia";
import { CheckCircle2, Circle, X } from "@lucide/vue";
import api from "@/lib/axios";
import { useAccountStore } from "@/stores/account";
import { useBudgetStore } from "@/stores/budget";
import { useAuthStore } from "@/stores/auth";

// Panduan awal untuk pengguna baru. Hilang sendiri saat semua langkah selesai,
// atau bisa ditutup (disimpan per pengguna di perangkat ini).
const authStore = useAuthStore();
const { accounts } = storeToRefs(useAccountStore());
const { budgets } = storeToRefs(useBudgetStore());
const hasTransaction = ref(null);
const dismissKey = () => `ledger:onboarding-dismissed:${authStore.user?.id || "anon"}`;
const dismissed = ref(localStorage.getItem(dismissKey()) === "1");

const steps = computed(() => [
    { key: "account", label: "Tambah dompet atau rekening", done: accounts.value.length > 0, to: "/accounts" },
    { key: "transaction", label: "Catat transaksi pertama", done: hasTransaction.value === true, to: "/transactions/create" },
    { key: "budget", label: "Atur anggaran bulan ini", done: budgets.value.length > 0, to: "/budget" },
    { key: "email", label: "Verifikasi email", done: Boolean(authStore.user?.email_verified_at), to: "/settings" },
]);
const doneCount = computed(() => steps.value.filter((step) => step.done).length);
const visible = computed(
    () => !dismissed.value && hasTransaction.value !== null && doneCount.value < steps.value.length,
);

function dismiss() {
    localStorage.setItem(dismissKey(), "1");
    dismissed.value = true;
}

onMounted(async () => {
    if (dismissed.value) return;
    try {
        const { data } = await api.get("/api/transactions", { params: { per_page: 1 } });
        hasTransaction.value = (data.meta?.total ?? data.data?.length ?? 0) > 0;
    } catch {
        hasTransaction.value = null;
    }
});
</script>
<template>
    <section v-if="visible" class="surface-card p-5 space-y-3" aria-labelledby="onboarding-title">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h2 id="onboarding-title" class="font-bold text-ink-900">Mulai pakai Ledger</h2>
                <p class="text-xs text-ink-500">{{ doneCount }} dari {{ steps.length }} langkah selesai</p>
            </div>
            <button type="button" class="icon-button" aria-label="Tutup panduan" @click="dismiss">
                <X class="w-4 h-4" />
            </button>
        </div>
        <ul class="grid gap-2 sm:grid-cols-2">
            <li v-for="step in steps" :key="step.key">
                <router-link
                    :to="step.to"
                    class="flex items-center gap-2 rounded-xl border border-line-200 px-3 py-2.5 text-sm"
                    :class="step.done ? 'text-ink-400 line-through' : 'text-ink-900 font-semibold hover:bg-base-50'"
                >
                    <CheckCircle2 v-if="step.done" class="w-4 h-4 text-income-600 shrink-0" />
                    <Circle v-else class="w-4 h-4 text-ink-300 shrink-0" />
                    {{ step.label }}
                </router-link>
            </li>
        </ul>
    </section>
</template>
