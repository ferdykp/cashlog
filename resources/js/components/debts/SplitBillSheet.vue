<script setup>
// Bagi tagihan: rata, nominal sendiri, atau per item (bisa dari hasil scan struk).
import { computed, ref, watch } from "vue";
import { Loader2, Plus, Trash2, UserPlus, X } from "@lucide/vue";
import api from "@/lib/axios";
import Sheet from "@/components/ui/Sheet.vue";
import MoneyInput from "@/components/MoneyInput.vue";
import ShareTextSheet from "@/components/debts/ShareTextSheet.vue";
import { equalSplit, itemSplit } from "@/components/debts/splitMath";
import { useCategoryStore } from "@/stores/category";
import { useNotificationStore } from "@/stores/notification";
import { formatRupiah } from "@/utils/formatters";
import { localDate } from "@/utils/dates";

const props = defineProps({
    open: { type: Boolean, default: false },
    people: { type: Array, default: () => [] },
    accounts: { type: Array, default: () => [] },
});
const emit = defineEmits(["close", "saved"]);
const notify = useNotificationStore();
const categoryStore = useCategoryStore();
const ME = "Kamu";

const blank = () => ({
    title: "",
    total: "",
    date: localDate(),
    due_date: "",
    account_id: props.accounts[0]?.id || "",
    category_id: "",
    method: "equal",
    includeMe: true,
    friends: [],
    custom: {},
    items: [],
    charges: { tax: "", service: "", discount: "" },
});
const form = ref(blank());
const newFriend = ref("");
const saving = ref(false);
const saved = ref(null);

watch(
    () => props.open,
    (open) => {
        if (!open) return;
        form.value = blank();
        if (!categoryStore.categories.length) categoryStore.fetchCategories();
        // Draf dari halaman Scan struk.
        try {
            const draft = JSON.parse(sessionStorage.getItem("ledger.splitDraft") || "null");
            if (draft) {
                sessionStorage.removeItem("ledger.splitDraft");
                form.value.title = draft.title || "";
                form.value.date = draft.date || localDate();
                form.value.total = draft.total || "";
                if (draft.items?.length) {
                    form.value.method = "items";
                    form.value.items = draft.items.map((item) => ({ name: item.name, price: String(item.price), people: [] }));
                    form.value.charges = { tax: draft.charges?.tax || "", service: draft.charges?.service || "", discount: draft.charges?.discount || "" };
                }
            }
        } catch {
            /* draf rusak: abaikan */
        }
    },
);

const participants = computed(() => [...(form.value.includeMe ? [ME] : []), ...form.value.friends.map((f) => f.name)]);
const itemResult = computed(() => itemSplit(form.value.items, participants.value, form.value.charges));
const total = computed(() => (form.value.method === "items" ? itemResult.value.total : Math.round(Number(form.value.total) || 0)));
const shares = computed(() => {
    const names = participants.value;
    if (!names.length) return [];
    if (form.value.method === "equal") return equalSplit(total.value, names.length);
    if (form.value.method === "items") return itemResult.value.shares;
    return names.map((name) => Math.round(Number(form.value.custom[name]) || 0));
});
const assigned = computed(() => shares.value.reduce((a, b) => a + b, 0));
const gap = computed(() => total.value - assigned.value);
const canSave = computed(() => form.value.title.trim() && total.value > 0 && form.value.friends.length && gap.value === 0);

function addFriend() {
    const name = newFriend.value.trim().replace(/\s+/g, " ");
    if (!name) return;
    if (participants.value.some((n) => n.toLowerCase() === name.toLowerCase()) || name.toLowerCase() === "aku") {
        newFriend.value = "";
        return;
    }
    const known = props.people.find((p) => p.person_name.toLowerCase() === name.toLowerCase());
    form.value.friends.push({ name: known?.person_name || name, phone: known?.person_phone || "" });
    newFriend.value = "";
}
function removeFriend(index) {
    const [removed] = form.value.friends.splice(index, 1);
    form.value.items.forEach((item) => (item.people = item.people.filter((n) => n !== removed.name)));
}
function toggleItemPerson(item, name) {
    item.people = item.people.includes(name) ? item.people.filter((n) => n !== name) : [...item.people, name];
}
function addItem() {
    form.value.items.push({ name: "", price: "", people: [] });
}

async function save() {
    if (!canSave.value || saving.value) return;
    saving.value = true;
    const names = participants.value;
    const payload = {
        title: form.value.title.trim(),
        total_amount: String(total.value),
        my_share: String(form.value.includeMe ? shares.value[0] : 0),
        date: form.value.date,
        due_date: form.value.due_date || null,
        method: form.value.method,
        account_id: form.value.account_id || null,
        category_id: form.value.account_id ? form.value.category_id || null : null,
        participants: form.value.friends.map((friend) => ({ name: friend.name, phone: friend.phone || null, amount: String(shares.value[names.indexOf(friend.name)]) })),
        items: form.value.method === "items" ? form.value.items.filter((i) => i.name && Number(i.price) > 0).map((i) => ({ name: i.name, price: String(Math.round(Number(i.price))), people: i.people })) : null,
    };
    try {
        const { data } = await api.post("/api/split-bills", payload);
        notify.notify({ message: "Patungannya udah dicatat!" });
        saved.value = data.data;
    } catch (error) {
        notify.notify({ message: error.response?.data?.message || "Belum berhasil disimpan. Coba lagi ya.", type: "error" });
    } finally {
        saving.value = false;
    }
}
async function buildGroupText(paymentInfo) {
    const { data } = await api.post(`/api/split-bills/${saved.value.id}/share-text`, { payment_info: paymentInfo || null });
    return data.text;
}
function finish() {
    saved.value = null;
    emit("saved");
}
</script>

<template>
    <Sheet :open="open && !saved" title="Bagi tagihan" subtitle="Kamu bayar dulu, bagian teman jadi piutang." width="620px" @close="emit('close')">
        <form id="split-form" class="grid gap-4" @submit.prevent="save">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <label class="field"><span>Buat apa?</span><input v-model="form.title" required maxlength="120" placeholder="Bakso Pak Kumis" /></label>
                <label class="field"><span>Tanggal</span><input v-model="form.date" type="date" required /></label>
            </div>

            <fieldset class="grid gap-2">
                <legend class="field-label">Siapa aja yang ikut?</legend>
                <div class="flex flex-wrap gap-2">
                    <button type="button" class="chip" :aria-pressed="form.includeMe" @click="form.includeMe = !form.includeMe">{{ form.includeMe ? "✓ " : "" }}Aku ikut</button>
                    <span v-for="(friend, i) in form.friends" :key="friend.name" class="chip chip-static">{{ friend.name }}
                        <button type="button" class="split-chip-x" :aria-label="`Hapus ${friend.name}`" @click="removeFriend(i)"><X aria-hidden="true" /></button>
                    </span>
                </div>
                <div class="flex gap-2">
                    <input v-model="newFriend" class="input flex-1" list="split-people" placeholder="Nama teman, Enter buat nambah" @keydown.enter.prevent="addFriend" />
                    <button type="button" class="btn btn-secondary" @click="addFriend"><UserPlus aria-hidden="true" />Tambah</button>
                </div>
                <datalist id="split-people"><option v-for="p in people" :key="p.person_name" :value="p.person_name" /></datalist>
            </fieldset>

            <div class="seg" role="group" aria-label="Cara bagi">
                <button type="button" class="seg-item" :aria-pressed="form.method === 'equal'" @click="form.method = 'equal'">Rata</button>
                <button type="button" class="seg-item" :aria-pressed="form.method === 'custom'" @click="form.method = 'custom'">Nominal sendiri</button>
                <button type="button" class="seg-item" :aria-pressed="form.method === 'items'" @click="form.method = 'items'">Per item</button>
            </div>

            <label v-if="form.method !== 'items'" class="field"><span>Total tagihan</span><MoneyInput v-model="form.total" required class="money" placeholder="180.000" /></label>

            <div v-if="form.method === 'items'" class="grid gap-3">
                <div v-for="(item, i) in form.items" :key="i" class="split-item">
                    <div class="flex gap-2">
                        <input v-model="item.name" class="input flex-1" placeholder="Nama item" aria-label="Nama item" />
                        <MoneyInput v-model="item.price" class="money split-item-price" placeholder="Harga" aria-label="Harga item" />
                        <button type="button" class="icon-btn is-sm is-danger" aria-label="Hapus item" @click="form.items.splice(i, 1)"><Trash2 aria-hidden="true" /></button>
                    </div>
                    <div class="flex flex-wrap gap-1">
                        <button v-for="name in participants" :key="name" type="button" class="chip is-sm" :aria-pressed="item.people.includes(name)" @click="toggleItemPerson(item, name)">{{ name }}</button>
                        <small v-if="!item.people.length" class="text-xs text-faint self-center">belum dipilih = dibagi semua</small>
                    </div>
                </div>
                <button type="button" class="btn btn-ghost btn-sm justify-self-start" @click="addItem"><Plus aria-hidden="true" />Tambah item</button>
                <div class="grid grid-cols-3 gap-2">
                    <label class="field"><span>Pajak</span><MoneyInput v-model="form.charges.tax" class="money" placeholder="0" /></label>
                    <label class="field"><span>Servis</span><MoneyInput v-model="form.charges.service" class="money" placeholder="0" /></label>
                    <label class="field"><span>Diskon</span><MoneyInput v-model="form.charges.discount" class="money" placeholder="0" /></label>
                </div>
                <p class="text-xs text-muted">Pajak, servis, dan diskon dibagi sebanding pesanan masing-masing. Total: <b class="money">{{ formatRupiah(total, 0) }}</b></p>
            </div>

            <div v-if="participants.length" class="split-shares">
                <div v-for="(name, i) in participants" :key="name" class="split-share-row">
                    <span>{{ name }}</span>
                    <MoneyInput v-if="form.method === 'custom'" v-model="form.custom[name]" class="money split-item-price" placeholder="0" :aria-label="`Bagian ${name}`" />
                    <b v-else class="money">{{ formatRupiah(shares[i] || 0, 0) }}</b>
                </div>
                <p v-if="gap !== 0 && total > 0" class="text-xs" :class="gap > 0 ? 'text-warn' : 'text-neg'">{{ gap > 0 ? `Masih kurang ${formatRupiah(gap, 0)} yang belum dibagi.` : `Kelebihan ${formatRupiah(-gap, 0)} dari total.` }}</p>
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <label class="field"><span>Kamu bayar pakai</span>
                    <select v-model="form.account_id">
                        <option v-for="a in accounts" :key="a.id" :value="a.id">{{ a.name }} · {{ formatRupiah(a.balance, 0) }}</option>
                        <option value="">Udah aku catat sendiri, jangan potong saldo</option>
                    </select>
                </label>
                <label v-if="form.account_id && form.includeMe" class="field"><span>Kategori bagianmu</span>
                    <select v-model="form.category_id">
                        <option value="">Tanpa kategori</option>
                        <option v-for="c in categoryStore.expenseCategories" :key="c.id" :value="c.id">{{ c.name }}</option>
                    </select>
                </label>
            </div>
            <label class="field"><span>Ditagih paling lambat (opsional)</span><input v-model="form.due_date" type="date" /></label>
            <p class="text-xs text-faint">{{ form.account_id ? "Total keluar dari dompet. Cuma bagianmu yang dihitung pengeluaran, bagian teman jadi piutang." : "Saldo gak diubah, cuma piutangnya yang dicatat." }}</p>
        </form>
        <template #footer>
            <button type="button" class="btn btn-secondary" @click="emit('close')">Batal</button>
            <button type="submit" form="split-form" class="btn btn-primary" :disabled="!canSave || saving"><Loader2 v-if="saving" class="animate-spin" aria-hidden="true" />Simpan & bikin tagihan</button>
        </template>
    </Sheet>
    <ShareTextSheet :open="!!saved" title="Kirim ke grup" :build="buildGroupText" @close="finish" />
</template>

<style scoped>
.split-chip-x { display: inline-grid; place-items: center; margin-left: 4px; border: 0; background: none; color: inherit; cursor: pointer; }
.split-chip-x svg { width: 12px; height: 12px; }
.split-item { display: grid; gap: 6px; padding: 10px; border: 1px solid var(--line); border-radius: 14px; }
.split-item-price { max-width: 140px; }
.split-shares { display: grid; gap: 6px; padding: 12px 14px; border-radius: 16px; background: var(--surface-2); }
.split-share-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
</style>
