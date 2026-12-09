<script setup>
// The one place transactions are written: chat line → draft, big amount,
// category chips, wallet + date cards, swipe to save. Used full-screen on
// /transactions/create and as the "Habis beli apa?" panel on the desktop home.
import { computed, nextTick, onMounted, ref, watch } from "vue";
import { storeToRefs } from "pinia";
import { ArrowLeft, Banknote, Building2, CalendarDays, Check, CreditCard, Delete, Plus, Smartphone, Wallet } from "@lucide/vue";
import api from "@/lib/axios";
import { localDate, localMonth } from "@/utils/dates";
import { compareDecimal, subtractDecimal } from "@/utils/decimal";
import { formatRupiah } from "@/utils/formatters";
import { accountTypeLabel, categoryStyle, creditAvailable, haptic } from "@/lib/ui";
import { useAccountStore } from "@/stores/account";
import { useAuthStore } from "@/stores/auth";
import { useBudgetStore } from "@/stores/budget";
import { useCategoryStore } from "@/stores/category";
import { useNotificationStore } from "@/stores/notification";
import ChatInput from "@/components/ui/ChatInput.vue";
import MoneyInput from "@/components/MoneyInput.vue";
import Sheet from "@/components/ui/Sheet.vue";
import SwipeToSave from "@/components/ui/SwipeToSave.vue";

const props = defineProps({
    variant: { type: String, default: "page" }, // "page" | "panel"
    editId: { type: [String, Number], default: null },
    initial: { type: Object, default: () => ({}) },
});
const emit = defineEmits(["saved", "back"]);

const accountStore = useAccountStore();
const categoryStore = useCategoryStore();
const budgetStore = useBudgetStore();
const authStore = useAuthStore();
const notify = useNotificationStore();
const { accounts } = storeToRefs(accountStore);
const { categories } = storeToRefs(categoryStore);
const isEdit = computed(() => Boolean(props.editId));
const isPage = computed(() => props.variant === "page");

const TYPES = [
    { id: "expense", label: "Keluar" },
    { id: "income", label: "Masuk" },
    { id: "transfer", label: "Pindah" },
];

const lastAccountKey = () => `ledger:last-account:${authStore.user?.id || "anon"}`;
const activeAccounts = computed(() => accounts.value.filter((account) => !account.is_archived));
function preferredAccountId(list) {
    const active = list.filter((account) => !account.is_archived);
    const remembered = localStorage.getItem(lastAccountKey());
    return (active.find((account) => String(account.id) === remembered) || active[0] || list[0])?.id || "";
}

const q = props.initial;
const form = ref({
    type: ["income", "expense", "transfer"].includes(q.type) ? q.type : "expense",
    amount: q.amount ? String(q.amount) : "",
    category_id: q.category_id ? Number(q.category_id) : null,
    account_id: q.account_id ? Number(q.account_id) : "",
    to_account_id: q.to_account_id ? Number(q.to_account_id) : "",
    date: q.date || localDate(),
    note: q.note || "",
    goal_obligation_id: q.goal_obligation_id || null,
    idempotency_key: null,
});
watch(
    () => [form.value.type, form.value.amount, form.value.account_id, form.value.to_account_id, form.value.category_id, form.value.date, form.value.note],
    () => (form.value.idempotency_key = null),
);
watch(
    accounts,
    (list) => {
        if (list.length && !form.value.account_id) form.value.account_id = preferredAccountId(list);
    },
    { immediate: true, deep: true },
);

function setType(type) {
    if (form.value.type === type) return;
    form.value.type = type;
    form.value.category_id = null;
    haptic(8);
}

/* ── Chat line ── */
const chatText = ref(q.q || "");
const parsing = ref(false);
const draft = ref(null);
const draftNote = ref("");
async function parseChat(text) {
    parsing.value = true;
    draftNote.value = "";
    try {
        const { data } = await api.post("/api/transactions/parse", { text });
        const d = data.data || {};
        form.value.type = d.type || form.value.type;
        if (d.amount) form.value.amount = String(d.amount).replace(/\.00$/, "");
        if (d.account_id) form.value.account_id = d.account_id;
        if (d.to_account_id) form.value.to_account_id = d.to_account_id;
        form.value.category_id = d.category_id || null;
        if (d.note) form.value.note = d.note;
        if (d.date) form.value.date = d.date;
        draft.value = d;
        if (d.ambiguous_account) draftNote.value = "Ada dua dompet disebut. Pilih satu di bawah ya.";
        else if (!d.amount) draftNote.value = "Nominalnya belum kebaca. Isi angkanya di bawah.";
        else if (!d.account_id) draftNote.value = "Dompetnya belum ketemu, pilih di bawah ya.";
        haptic(10);
    } catch (error) {
        notify.notify({ message: error.response?.data?.message || "Kalimatnya belum bisa kubaca. Isi manual dulu ya.", type: "error" });
    } finally {
        parsing.value = false;
    }
}
const draftChips = computed(() => {
    if (!draft.value) return [];
    const chips = [];
    const category = categories.value.find((item) => item.id === form.value.category_id);
    if (form.value.type === "transfer") chips.push({ key: "type", label: "Pindah dompet" });
    else if (category) chips.push({ key: "cat", label: category.name, style: categoryStyle(category.color), tone: true });
    else chips.push({ key: "type", label: form.value.type === "income" ? "Pemasukan" : "Pengeluaran" });
    if (form.value.amount) chips.push({ key: "amt", label: formatRupiah(form.value.amount) });
    const account = accounts.value.find((item) => item.id === form.value.account_id);
    if (draft.value.account_id && account) chips.push({ key: "acc", label: account.name, accent: true });
    const target = accounts.value.find((item) => item.id === form.value.to_account_id);
    if (draft.value.to_account_id && target) chips.push({ key: "to", label: `ke ${target.name}`, accent: true });
    return chips;
});

/* ── Amount + keypad ── */
const amountInput = ref(null);
const coarse = typeof window !== "undefined" && window.matchMedia?.("(pointer: coarse)").matches;
const showKeypad = computed(() => isPage.value && coarse);
const keys = ["1", "2", "3", "4", "5", "6", "7", "8", "9", "000", "0", "del"];
function press(key) {
    haptic(6);
    let whole = String(form.value.amount || "").split(".")[0];
    if (key === "del") whole = whole.slice(0, -1);
    else whole = (whole === "0" ? "" : whole) + key;
    whole = whole.replace(/^0+(?=\d)/, "").slice(0, 13);
    form.value.amount = whole === "0" ? "" : whole;
}

/* ── Categories ── */
const availableCategories = computed(() => categories.value.filter((cat) => cat.type === form.value.type));
const selectedCategory = computed(() => categories.value.find((cat) => cat.id === form.value.category_id) || null);
function pickCategory(cat) {
    form.value.category_id = form.value.category_id === cat.id ? null : cat.id;
    haptic(8);
}
const budgetHint = computed(() => {
    if (form.value.type !== "expense" || !selectedCategory.value) return null;
    const budget = budgetStore.budgets.find((item) => Number(item.category_id) === Number(selectedCategory.value.id));
    if (!budget) return null;
    const left = subtractDecimal(budget.remaining_amount ?? "0", form.value.amount || "0");
    return { name: selectedCategory.value.name.toLowerCase(), left, over: compareDecimal(left, "0.00") < 0 };
});

/* ── Accounts ── */
const pickerFor = ref(null); // "account_id" | "to_account_id"
const fromAccount = computed(() => accounts.value.find((item) => item.id === form.value.account_id) || null);
const toAccount = computed(() => accounts.value.find((item) => item.id === form.value.to_account_id) || null);
function accountIcon(type) {
    return { bank: Building2, ewallet: Smartphone, cash: Banknote, credit_card: CreditCard }[type] || Wallet;
}
function accountBalance(account) {
    if (!account) return "";
    const credit = creditAvailable(account);
    return credit !== null ? `Sisa limit ${formatRupiah(credit)}` : formatRupiah(account.balance || "0");
}
function pickAccount(account) {
    form.value[pickerFor.value] = account.id;
    pickerFor.value = null;
    haptic(8);
}
const pickerChoices = computed(() =>
    pickerFor.value === "to_account_id" ? activeAccounts.value.filter((account) => account.id !== form.value.account_id) : activeAccounts.value,
);
const dateLabel = computed(() => {
    if (form.value.date === localDate()) return "Hari ini";
    const yesterday = new Date();
    yesterday.setDate(yesterday.getDate() - 1);
    if (form.value.date === localDate(yesterday)) return "Kemarin";
    return new Date(`${form.value.date}T00:00:00`).toLocaleDateString("id-ID", { day: "numeric", month: "short", year: "numeric" });
});
const dateLong = computed(() => new Date(`${form.value.date}T00:00:00`).toLocaleDateString("id-ID", { weekday: "long", day: "numeric", month: "short" }));
function openPicker(event) {
    try {
        event.target.showPicker?.();
    } catch {
        /* the native control still works */
    }
}

/* ── Quick add category / account ── */
const catSheet = ref(false);
const savingCat = ref(false);
const newCat = ref({ name: "", color: "#B75A4E" });
const swatches = ["#B75A4E", "#536F83", "#A97842", "#6D7284", "#6D9B7A", "#8B5CF6", "#08796D", "#C2410C"];
async function createCategory() {
    if (!newCat.value.name.trim()) return;
    savingCat.value = true;
    try {
        const created = await categoryStore.addCategory({ name: newCat.value.name.trim(), type: form.value.type, color: newCat.value.color });
        form.value.category_id = created.id;
        catSheet.value = false;
        newCat.value = { name: "", color: "#B75A4E" };
        notify.notify({ message: "Kategori baru siap dipakai.", type: "success" });
    } catch (error) {
        notify.notify({ message: error.response?.data?.message || "Kategori belum bisa dibuat.", type: "error" });
    } finally {
        savingCat.value = false;
    }
}

/* ── Save ── */
const saving = ref(false);
const fieldErrors = ref({});
const fieldLabels = { amount: "Nominal", account_id: "Dompet", to_account_id: "Dompet tujuan", category_id: "Kategori", date: "Tanggal", note: "Catatan", type: "Jenis" };
const fieldErrorList = computed(() =>
    Object.entries(fieldErrors.value).map(([field, messages]) => ({ field, label: fieldLabels[field] || field, message: Array.isArray(messages) ? messages[0] : messages })),
);
const canSave = computed(
    () => Boolean(form.value.amount) && compareDecimal(form.value.amount || "0", "0.00") > 0 && Boolean(form.value.account_id) && (form.value.type !== "transfer" || Boolean(form.value.to_account_id)),
);

async function save(again = false) {
    if (saving.value) return;
    if (!form.value.amount || compareDecimal(form.value.amount, "0.00") <= 0) {
        notify.notify({ message: "Isi dulu nominalnya ya.", type: "error" });
        amountInput.value?.$el?.querySelector("input")?.focus();
        return;
    }
    if (!form.value.account_id) return notify.notify({ message: "Pilih dompet yang dipakai dulu.", type: "error" });
    if (form.value.type === "transfer" && !form.value.to_account_id) return notify.notify({ message: "Mau dipindah ke dompet mana?", type: "error" });
    if (form.value.type === "transfer" && String(form.value.account_id) === String(form.value.to_account_id))
        return notify.notify({ message: "Dompet tujuan harus beda dari dompet asal.", type: "error" });

    const payload = { ...form.value };
    if (!payload.goal_obligation_id) delete payload.goal_obligation_id;
    if (!isEdit.value && !payload.idempotency_key) {
        payload.idempotency_key = window.crypto?.randomUUID?.() || `${Date.now()}-${Math.random().toString(36).slice(2)}`;
        form.value.idempotency_key = payload.idempotency_key;
    }
    if (payload.type === "transfer") payload.category_id = null;
    else payload.to_account_id = null;
    const category = categories.value.find((item) => item.id === payload.category_id);
    if (category && category.type !== payload.type) payload.category_id = null;

    saving.value = true;
    fieldErrors.value = {};
    try {
        if (isEdit.value) await api.put(`/api/transactions/${props.editId}`, payload);
        else await api.post("/api/transactions", payload);
        window.dispatchEvent(new Event("ledger:data-changed"));
        if (!isEdit.value) localStorage.setItem(lastAccountKey(), String(payload.account_id));
        notify.notify({ message: isEdit.value ? "Perubahan disimpan. Saldo ikut disesuaikan." : "Sip, sudah dicatat!", type: "success" });
        await accountStore.fetchAccounts();
        if (again || !isPage.value) {
            form.value.amount = "";
            form.value.note = "";
            form.value.category_id = null;
            form.value.goal_obligation_id = null;
            chatText.value = "";
            draft.value = null;
            await nextTick();
            form.value.idempotency_key = null;
            if (again) amountInput.value?.$el?.querySelector("input")?.focus();
        }
        emit("saved", { again });
    } catch (error) {
        if (error.response?.status === 422 && error.response.data?.errors) fieldErrors.value = error.response.data.errors;
        notify.notify({ message: error.response?.data?.message || "Gagal mencatat transaksi.", type: "error" });
    } finally {
        saving.value = false;
    }
}

onMounted(async () => {
    const requests = [];
    if (!accountStore.hasFetched) requests.push(accountStore.fetchAccounts());
    if (!categoryStore.hasFetched) requests.push(categoryStore.fetchCategories());
    if (!budgetStore.hasFetched) requests.push(budgetStore.fetchBudgets(localMonth()));
    await Promise.all(requests);
    if (accounts.value.length && !form.value.account_id) form.value.account_id = preferredAccountId(accounts.value);

    if (isEdit.value) {
        try {
            const res = await api.get(`/api/transactions/${props.editId}`);
            const tx = res.data.data || res.data;
            form.value = {
                type: tx.type,
                amount: tx.amount,
                category_id: tx.category_id,
                account_id: tx.account_id,
                to_account_id: tx.related_account_id || "",
                date: tx.date,
                note: tx.note || "",
                goal_obligation_id: tx.goal_obligation_id || null,
                idempotency_key: null,
            };
        } catch {
            notify.notify({ message: "Transaksi ini tidak bisa dimuat.", type: "error" });
            emit("back");
        }
        return;
    }
    if (q.q) await parseChat(q.q);
    else if (isPage.value) {
        await nextTick();
        amountInput.value?.$el?.querySelector("input")?.focus({ preventScroll: true });
    }
});
</script>

<template>
    <form class="composer" :class="`is-${variant}`" novalidate @submit.prevent="save(false)">
        <div class="composer-top">
            <button v-if="isPage" type="button" class="icon-btn" aria-label="Kembali" @click="emit('back')"><ArrowLeft aria-hidden="true" /></button>
            <h1 v-if="!isPage" class="composer-heading">Habis beli apa?</h1>
            <h1 v-else class="sr-only">{{ isEdit ? "Ubah transaksi" : "Catat transaksi" }}</h1>
            <div class="seg composer-seg" role="group" aria-label="Jenis transaksi">
                <button v-for="type in TYPES" :key="type.id" type="button" class="seg-item" :aria-pressed="form.type === type.id" @click="setType(type.id)">
                    {{ type.label }}
                </button>
            </div>
        </div>

        <div v-if="!isEdit" class="composer-chat">
            <ChatInput v-model="chatText" :busy="parsing" placeholder="kopi susu 28rb pakai gopay" label="Tulis transaksi kayak chat" @submit="parseChat" />
            <div v-if="draftChips.length" class="chat-chips" role="status" aria-live="polite">
                <span class="text-muted">Oke, aku catat:</span>
                <span v-for="chip in draftChips" :key="chip.key" class="chip-static" :class="{ 'cat-tone': chip.tone, 'is-accent': chip.accent }" :style="chip.style">{{ chip.label }}</span>
            </div>
            <p v-if="draftNote" class="composer-draft-note">{{ draftNote }}</p>
        </div>

        <div class="composer-amount">
            <input v-model="form.note" class="composer-note" type="text" maxlength="500" :placeholder="form.type === 'transfer' ? 'Catatan (opsional)' : 'Buat apa? (opsional)'" aria-label="Catatan" />
            <label class="composer-amount-row">
                <span class="composer-rp" aria-hidden="true">Rp</span>
                <MoneyInput
                    ref="amountInput"
                    v-model="form.amount"
                    :show-prefix="false"
                    aria-label="Jumlah transaksi"
                    placeholder="0"
                    :inputmode="showKeypad ? 'none' : 'decimal'"
                    class="composer-amount-input transaction-amount"
                    @keydown.enter.prevent="save(false)"
                />
            </label>
            <p v-if="budgetHint" class="composer-hint">
                <template v-if="!budgetHint.over">Jatah {{ budgetHint.name }} kamu tinggal <b class="text-accent-ink">{{ formatRupiah(budgetHint.left) }}</b></template>
                <template v-else>Lewat dari jatah {{ budgetHint.name }} <b class="text-neg">{{ formatRupiah(budgetHint.left.replace("-", "")) }}</b>. Gak apa, dicatat aja.</template>
            </p>
            <p v-else-if="fromAccount && form.type !== 'income'" class="composer-hint">Saldo {{ fromAccount.name }}: {{ accountBalance(fromAccount) }}</p>
        </div>

        <div v-if="form.type !== 'transfer'" class="composer-cats">
            <div class="composer-cats-rail no-scrollbar" role="group" aria-label="Kategori">
                <button
                    v-for="cat in availableCategories"
                    :key="cat.id"
                    type="button"
                    class="chip cat-tone"
                    :style="categoryStyle(cat.color)"
                    :aria-pressed="form.category_id === cat.id"
                    @click="pickCategory(cat)"
                >
                    <i class="chip-dot" aria-hidden="true" />{{ cat.name }}
                </button>
                <button type="button" class="chip is-dashed" @click="catSheet = true"><Plus class="h-4 w-4" aria-hidden="true" />Kategori</button>
            </div>
        </div>

        <div class="composer-cards">
            <button type="button" class="composer-card is-wallet" @click="pickerFor = 'account_id'">
                <span class="composer-card-label">{{ form.type === "income" ? "Masuk ke" : form.type === "transfer" ? "Dari" : "Bayar pakai" }}</span>
                <b>{{ fromAccount?.name || "Pilih dompet" }}</b>
                <span class="composer-card-sub money">{{ fromAccount ? accountBalance(fromAccount) : "Belum dipilih" }}</span>
            </button>
            <button v-if="form.type === 'transfer'" type="button" class="composer-card" @click="pickerFor = 'to_account_id'">
                <span class="composer-card-label">Ke</span>
                <b>{{ toAccount?.name || "Pilih tujuan" }}</b>
                <span class="composer-card-sub money">{{ toAccount ? accountBalance(toAccount) : "Belum dipilih" }}</span>
            </button>
            <div class="composer-card is-date">
                <span class="composer-card-label">Kapan?</span>
                <b>{{ dateLabel }}</b>
                <span class="composer-card-sub flex items-center gap-1.5"><CalendarDays class="h-3.5 w-3.5" aria-hidden="true" />{{ dateLong }}</span>
                <input v-model="form.date" class="composer-date-input" type="date" required aria-label="Tanggal transaksi" @click="openPicker" />
            </div>
        </div>

        <ul v-if="fieldErrorList.length" class="notice notice-danger flex-col gap-1" role="alert">
            <li v-for="item in fieldErrorList" :key="item.field"><strong>{{ item.label }}:</strong> {{ item.message }}</li>
        </ul>

        <div v-if="showKeypad" class="keypad" aria-label="Tombol angka">
            <button v-for="key in keys" :key="key" type="button" :aria-label="key === 'del' ? 'Hapus angka' : key" @click="press(key)">
                <Delete v-if="key === 'del'" aria-hidden="true" />
                <template v-else>{{ key }}</template>
            </button>
        </div>

        <div class="composer-actions">
            <SwipeToSave
                :label="isEdit ? 'Geser buat simpan perubahan' : 'Geser buat simpan'"
                :hint="isPage ? '' : 'atau tekan Enter'"
                :busy="saving"
                :disabled="!canSave"
                @confirm="save(false)"
            />
            <button v-if="!isEdit && isPage" type="button" class="btn btn-ghost btn-sm" :disabled="saving" @click="save(true)">
                <Check aria-hidden="true" />Simpan &amp; catat lagi
            </button>
        </div>

        <Sheet :open="pickerFor !== null" :title="pickerFor === 'to_account_id' ? 'Pindah ke dompet mana?' : 'Pakai dompet yang mana?'" @close="pickerFor = null">
            <div class="list" role="listbox" :aria-label="pickerFor === 'to_account_id' ? 'Dompet tujuan' : 'Dompet'">
                <button
                    v-for="account in pickerChoices"
                    :key="account.id"
                    type="button"
                    class="list-row"
                    role="option"
                    :aria-selected="form[pickerFor] === account.id"
                    @click="pickAccount(account)"
                >
                    <span class="cat-badge" :style="categoryStyle(account.color || '#536F83')"><component :is="accountIcon(account.type)" aria-hidden="true" /></span>
                    <span class="list-row-main"><span class="list-row-title">{{ account.name }}</span><span class="list-row-meta">{{ accountTypeLabel(account.type) }}</span></span>
                    <span class="list-row-amount">{{ accountBalance(account) }}</span>
                    <Check v-if="form[pickerFor] === account.id" class="h-4 w-4 text-accent-ink" aria-hidden="true" />
                </button>
                <p v-if="!pickerChoices.length" class="py-6 text-center text-sm text-muted">Belum ada dompet lain.</p>
            </div>
            <template #footer>
                <router-link to="/accounts" class="btn btn-secondary btn-sm"><Plus aria-hidden="true" />Tambah dompet</router-link>
            </template>
        </Sheet>

        <Sheet :open="catSheet" title="Kategori baru" :subtitle="form.type === 'income' ? 'Buat pemasukan' : 'Buat pengeluaran'" width="440px" @close="catSheet = false">
            <div class="flex flex-col gap-4">
                <label class="field">
                    <span>Namanya apa?</span>
                    <input v-model="newCat.name" type="text" maxlength="60" placeholder="mis. Kopi, Skincare, Hadiah" @keydown.enter.prevent="createCategory" />
                </label>
                <div class="field">
                    <span>Warna</span>
                    <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Warna kategori">
                        <button
                            v-for="color in swatches"
                            :key="color"
                            type="button"
                            role="radio"
                            class="swatch cat-tone"
                            :style="categoryStyle(color)"
                            :aria-checked="newCat.color === color"
                            :aria-label="`Warna ${color}`"
                            @click="newCat.color = color"
                        />
                    </div>
                </div>
            </div>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="catSheet = false">Batal</button>
                <button type="button" class="btn btn-primary" :disabled="savingCat || !newCat.name.trim()" @click="createCategory">{{ savingCat ? "Menyimpan…" : "Simpan kategori" }}</button>
            </template>
        </Sheet>
    </form>
</template>
