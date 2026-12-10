<script setup>
// Tabungan bareng: progres tiap target, siapa setor berapa, dan riwayatnya.
import { computed, ref } from "vue";
import { storeToRefs } from "pinia";
import { Loader2, PiggyBank, Plus } from "@lucide/vue";
import api from "@/lib/axios";
import Sheet from "@/components/ui/Sheet.vue";
import MoneyInput from "@/components/MoneyInput.vue";
import { useAccountStore } from "@/stores/account";
import { useNotificationStore } from "@/stores/notification";
import { formatRupiah } from "@/utils/formatters";
import { localDate } from "@/utils/dates";

const props = defineProps({ workspace: { type: Object, required: true } });
const emit = defineEmits(["update", "new-goal"]);
const notify = useNotificationStore();
const accountStore = useAccountStore();
const { accounts } = storeToRefs(accountStore);
const wallets = computed(() => accounts.value.filter((a) => !a.is_archived && ["cash", "bank", "ewallet"].includes(a.type)));

const tones = ["#C4F25A", "#9CC3E0", "#FFB4A6", "#C9B8F5", "#F2CF63"];
const memberTone = (userId) => tones[props.workspace.members.findIndex((m) => Number(m.id) === Number(userId)) % tones.length] || tones[0];
const firstName = (name) => String(name || "").split(" ")[0];
const meId = computed(() => Number(props.workspace.current_user_id));

const totalContributed = computed(() => props.workspace.members.reduce((sum, m) => sum + Number(m.total_contributed || 0), 0));

function shareOf(goal, member) {
    const row = goal.allocations?.find((a) => Number(a.user_id) === Number(member.id));
    return Number(row?.amount || 0);
}
function shareWidth(goal, member) {
    const target = Number(goal.target_amount) || 1;
    return `${Math.max(0, Math.min(100, (shareOf(goal, member) / target) * 100))}%`;
}
function dateLabel(value) {
    if (!value) return "";
    return new Date(`${String(value).slice(0, 10)}T00:00:00`).toLocaleDateString("id-ID", { day: "numeric", month: "short" });
}
function monthsLeft(goal) {
    if (!goal.target_date || Number(goal.remaining_amount) <= 0) return null;
    const end = new Date(`${String(goal.target_date).slice(0, 10)}T00:00:00`);
    const now = new Date();
    const months = Math.max(1, (end.getFullYear() - now.getFullYear()) * 12 + end.getMonth() - now.getMonth());
    return { months, perMonth: Math.ceil(Number(goal.remaining_amount) / months / Math.max(1, props.workspace.members.length)) };
}

const depositing = ref(null);
const form = ref({ amount: "", source_account_id: "", entry_date: localDate() });
const saving = ref(false);
function openDeposit(goal) {
    if (!accounts.value.length) accountStore.fetchAccounts();
    depositing.value = goal;
    form.value = { amount: "", source_account_id: wallets.value[0]?.id || "", entry_date: localDate(), idempotency_key: crypto.randomUUID?.() || String(Date.now()) };
}
async function deposit() {
    if (saving.value) return;
    saving.value = true;
    try {
        const { data } = await api.post(`/api/shared-workspaces/${props.workspace.id}/goals/${depositing.value.id}/deposits`, { ...form.value, amount: String(form.value.amount) });
        notify.notify({ message: `Mantap, ${formatRupiah(form.value.amount, 0)} masuk ke ${depositing.value.name}!` });
        depositing.value = null;
        emit("update", data.data);
        accountStore.fetchAccounts();
    } catch (error) {
        notify.notify({ message: error.response?.data?.message || "Setoran belum masuk. Coba lagi ya.", type: "error" });
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <section class="card card-lg savings" aria-labelledby="savings-title">
        <div class="card-head">
            <h2 id="savings-title" class="card-title"><PiggyBank aria-hidden="true" class="inline h-5 w-5" /> Tabungan bareng</h2>
            <button type="button" class="btn btn-ghost btn-sm" @click="emit('new-goal')"><Plus aria-hidden="true" />Target baru</button>
        </div>

        <div v-if="workspace.members.length" class="savings-members" aria-label="Total setoran per orang">
            <div v-for="member in workspace.members" :key="member.id" class="savings-member">
                <span class="savings-dot" :style="{ background: memberTone(member.id) }" aria-hidden="true" />
                <span class="min-w-0 flex-1 truncate">{{ Number(member.id) === meId ? "Kamu" : firstName(member.name) }}</span>
                <b class="money">{{ formatRupiah(member.total_contributed || 0, 0) }}</b>
                <small class="text-faint">{{ totalContributed ? Math.round((Number(member.total_contributed || 0) / totalContributed) * 100) : 0 }}%</small>
            </div>
        </div>

        <p v-if="!workspace.goals?.length" class="text-sm text-muted">Belum ada target. Bikin satu, misalnya "Liburan" atau "Dana nikah", terus setor bareng dari sini.</p>

        <article v-for="goal in workspace.goals" :key="goal.id" class="savings-goal">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <b class="block truncate">{{ goal.name }}</b>
                    <small class="text-muted">{{ formatRupiah(goal.funded_amount, 0) }} dari {{ formatRupiah(goal.target_amount, 0) }}<template v-if="goal.target_date"> · sampai {{ dateLabel(goal.target_date) }}</template></small>
                </div>
                <span class="savings-percent money">{{ goal.progress_percent }}%</span>
            </div>
            <div class="savings-bar" role="img" :aria-label="`${goal.progress_percent}% terkumpul`">
                <span v-for="member in workspace.members" :key="member.id" :style="{ width: shareWidth(goal, member), background: memberTone(member.id) }" />
            </div>
            <p v-if="monthsLeft(goal)" class="text-xs text-muted">Biar kekejar: sekitar {{ formatRupiah(monthsLeft(goal).perMonth, 0) }} per orang per bulan, {{ monthsLeft(goal).months }} bulan lagi.</p>
            <p v-else-if="Number(goal.remaining_amount) <= 0" class="text-xs text-pos">Target tercapai! 🎉</p>
            <ul v-if="goal.history?.length" class="savings-history">
                <li v-for="entry in goal.history.slice(0, 4)" :key="entry.id">
                    <span class="savings-dot" :style="{ background: memberTone(entry.user_id) }" aria-hidden="true" />
                    <span class="flex-1">{{ Number(entry.user_id) === meId ? "Kamu" : firstName(entry.name) }} {{ entry.action === "allocate" ? "setor" : "ambil" }}</span>
                    <span class="money" :class="entry.action === 'allocate' ? '' : 'text-neg'">{{ entry.action === "allocate" ? "+" : "−" }}{{ formatRupiah(entry.amount, 0) }}</span>
                    <small class="text-faint">{{ dateLabel(entry.allocation_date) }}</small>
                </li>
            </ul>
            <button type="button" class="btn btn-primary btn-sm justify-self-start" @click="openDeposit(goal)"><Plus aria-hidden="true" />Setor</button>
        </article>

        <Sheet :open="!!depositing" :title="depositing ? `Setor ke ${depositing.name}` : ''" subtitle="Saldo dompetmu berkurang, tabungan bareng nambah." @close="depositing = null">
            <form id="savings-deposit" class="grid gap-4" @submit.prevent="deposit">
                <label class="field"><span>Nominal</span><MoneyInput v-model="form.amount" required class="money" placeholder="500.000" /></label>
                <label class="field"><span>Dari dompet</span>
                    <select v-model="form.source_account_id" required>
                        <option v-for="a in wallets" :key="a.id" :value="a.id">{{ a.name }} · {{ formatRupiah(a.balance, 0) }}</option>
                    </select>
                </label>
                <label class="field"><span>Tanggal</span><input v-model="form.entry_date" type="date" required /></label>
            </form>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="depositing = null">Batal</button>
                <button type="submit" form="savings-deposit" class="btn btn-primary" :disabled="saving"><Loader2 v-if="saving" class="animate-spin" aria-hidden="true" />Setor</button>
            </template>
        </Sheet>
    </section>
</template>

<style scoped>
.savings { display: grid; gap: 16px; }
.savings-members { display: grid; gap: 6px; padding: 12px 14px; border-radius: 16px; background: var(--surface-2); font-size: 13px; }
.savings-member { display: flex; align-items: center; gap: 10px; }
.savings-dot { width: 10px; height: 10px; flex: none; border-radius: 999px; }
.savings-goal { display: grid; gap: 10px; padding-top: 14px; border-top: 1px solid var(--line); }
.savings-percent { font-family: var(--ff-display); font-size: 20px; font-weight: 600; }
.savings-bar { display: flex; height: 12px; overflow: hidden; border-radius: 999px; background: var(--surface-2); }
.savings-bar span { height: 100%; }
.savings-history { display: grid; gap: 4px; margin: 0; padding: 0; list-style: none; font-size: 12px; }
.savings-history li { display: flex; align-items: center; gap: 8px; }
</style>
