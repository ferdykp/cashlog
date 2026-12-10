<script setup>
// Onboarding singkat buat teman yang baru gabung: dompet + saldo, lalu pilihan lanjutan.
import { computed, onMounted, ref } from "vue";
import { useRouter } from "vue-router";
import { ArrowRight, Check, HandCoins, Loader2, MessageCircle, Plus, UsersRound } from "@lucide/vue";
import api from "@/lib/axios";
import MoneyInput from "@/components/MoneyInput.vue";
import BrandMark from "@/components/BrandMark.vue";
import { useAccountStore } from "@/stores/account";
import { useAuthStore } from "@/stores/auth";
import { useNotificationStore } from "@/stores/notification";
import { firstName } from "@/utils/formatters";

const router = useRouter();
const auth = useAuthStore();
const accountStore = useAccountStore();
const notify = useNotificationStore();
const step = ref(1);
const saving = ref(false);
const invitations = ref([]);

const presets = [
    { name: "Tunai", type: "cash" },
    { name: "BCA", type: "bank", provider: "bca" },
    { name: "Mandiri", type: "bank", provider: "mandiri" },
    { name: "BRI", type: "bank" },
    { name: "BNI", type: "bank" },
    { name: "Jago", type: "bank" },
    { name: "SeaBank", type: "bank", provider: "seabank" },
    { name: "blu", type: "bank", provider: "blu" },
    { name: "GoPay", type: "ewallet" },
    { name: "OVO", type: "ewallet" },
    { name: "DANA", type: "ewallet" },
    { name: "ShopeePay", type: "ewallet" },
];
const picked = ref([]);
const custom = ref("");
const isPicked = (name) => picked.value.some((p) => p.name === name);
function toggle(preset) {
    picked.value = isPicked(preset.name) ? picked.value.filter((p) => p.name !== preset.name) : [...picked.value, { ...preset, balance: "" }];
}
function addCustom() {
    const name = custom.value.trim();
    if (name && !isPicked(name)) picked.value.push({ name, type: "bank", balance: "" });
    custom.value = "";
}
const total = computed(() => picked.value.reduce((sum, p) => sum + (Number(p.balance) || 0), 0));

async function saveWallets() {
    if (!picked.value.length || saving.value) return;
    saving.value = true;
    try {
        for (const wallet of picked.value) {
            await accountStore.addAccount({ name: wallet.name, type: wallet.type, provider: wallet.provider || null, balance: String(wallet.balance || 0) });
        }
        step.value = 2;
    } catch (error) {
        notify.notify({ message: error.response?.data?.message || "Dompet belum tersimpan. Coba lagi ya.", type: "error" });
    } finally {
        saving.value = false;
    }
}
function finish(to = "/dashboard") {
    localStorage.setItem(`ledger:welcomed:${auth.user?.id}`, "1");
    router.replace(to);
}

onMounted(async () => {
    try {
        const { data } = await api.get("/api/shared-workspaces/invitations/pending");
        invitations.value = data.data || [];
    } catch {
        invitations.value = [];
    }
});
</script>

<template>
    <div class="welcome">
        <header class="welcome-head">
            <BrandMark />
            <button type="button" class="link text-sm" @click="finish()">Lewati</button>
        </header>

        <section v-if="step === 1" class="welcome-body">
            <span class="eyebrow">Langkah 1 dari 2</span>
            <h1>Hai{{ auth.user?.name ? `, ${firstName(auth.user.name)}` : "" }}! Uangmu ada di mana aja?</h1>
            <p class="text-muted">Pilih semua yang kamu pakai, terus isi saldonya sekarang. Kira-kira juga gak apa-apa, nanti bisa dibenerin.</p>
            <div class="flex flex-wrap gap-2">
                <button v-for="preset in presets" :key="preset.name" type="button" class="chip" :aria-pressed="isPicked(preset.name)" @click="toggle(preset)">{{ preset.name }}</button>
            </div>
            <div class="flex gap-2">
                <input v-model="custom" class="input flex-1" placeholder="Lainnya, misal: Bank Jatim" @keydown.enter.prevent="addCustom" />
                <button type="button" class="btn btn-secondary" @click="addCustom"><Plus aria-hidden="true" />Tambah</button>
            </div>
            <div v-if="picked.length" class="welcome-wallets">
                <label v-for="wallet in picked" :key="wallet.name" class="welcome-wallet">
                    <span>{{ wallet.name }}</span>
                    <MoneyInput v-model="wallet.balance" class="money" placeholder="0" :aria-label="`Saldo ${wallet.name}`" />
                </label>
                <p class="text-sm text-muted">Total: <b class="money">Rp{{ total.toLocaleString("id-ID") }}</b></p>
            </div>
            <button type="button" class="btn btn-primary btn-lg btn-block" :disabled="!picked.length || saving" @click="saveWallets"><Loader2 v-if="saving" class="animate-spin" aria-hidden="true" />Lanjut<ArrowRight aria-hidden="true" /></button>
        </section>

        <section v-else class="welcome-body">
            <span class="eyebrow">Langkah 2 dari 2</span>
            <h1>Beres! Mau lanjut ke mana?</h1>
            <p class="text-muted">Semua ini opsional, bisa nanti-nanti.</p>
            <div class="grid gap-3">
                <button v-if="invitations.length" type="button" class="welcome-option is-highlight" @click="finish('/kolaborasi')">
                    <UsersRound aria-hidden="true" /><span><b>Ada {{ invitations.length }} undangan tabungan bareng</b><small>Terima undangan dan mulai nabung bareng</small></span>
                </button>
                <button type="button" class="welcome-option" @click="finish('/settings/whatsapp')">
                    <MessageCircle aria-hidden="true" /><span><b>Nyatat lewat WhatsApp</b><small>Tinggal chat "makan 35rb gopay"</small></span>
                </button>
                <button type="button" class="welcome-option" @click="finish('/patungan')">
                    <HandCoins aria-hidden="true" /><span><b>Ada yang utang ke kamu?</b><small>Catat sekarang biar gak lupa</small></span>
                </button>
                <button type="button" class="welcome-option" @click="finish('/aset?tambah=1')">
                    <Check aria-hidden="true" /><span><b>Punya emas atau reksa dana?</b><small>Catat sebagai aset yang udah kamu punya, saldo gak kepotong</small></span>
                </button>
            </div>
            <button type="button" class="btn btn-primary btn-lg btn-block" @click="finish()">Ke beranda</button>
        </section>
    </div>
</template>

<style scoped>
.welcome { min-height: 100vh; max-width: 560px; margin: 0 auto; padding: 20px 20px 40px; display: grid; align-content: start; gap: 24px; }
.welcome-head { display: flex; justify-content: space-between; align-items: center; }
.welcome-body { display: grid; gap: 16px; }
.welcome-body h1 { font-family: var(--ff-display); font-size: 28px; line-height: 1.2; margin: 0; }
.welcome-wallets { display: grid; gap: 8px; padding: 14px; border-radius: 18px; background: var(--surface-2); }
.welcome-wallet { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.welcome-wallet > :last-child { max-width: 200px; }
.welcome-option { display: flex; align-items: center; gap: 14px; padding: 14px 16px; border: 1px solid var(--line); border-radius: 18px; background: var(--surface); color: inherit; text-align: left; cursor: pointer; }
.welcome-option svg { width: 22px; height: 22px; flex: none; color: var(--accent-ink); }
.welcome-option span { display: grid; gap: 2px; }
.welcome-option small { color: var(--muted); }
.welcome-option.is-highlight { border-color: var(--accent-ink); background: var(--accent-soft); }
</style>
