import { ref, onMounted } from "vue";
import { storeToRefs } from "pinia";
import api from "@/lib/axios";
import { useAccountStore } from "@/stores/account";
import { localDate } from "@/utils/dates";
import { useNotificationStore } from "@/stores/notification";
import { askConfirm } from "@/composables/useConfirm";

export function useBills() {
    const notify = useNotificationStore();
    const accountStore = useAccountStore();
    const { accounts } = storeToRefs(accountStore);
    const bills = ref([]),
        loading = ref(true),
        saving = ref(false),
        open = ref(false),
        editing = ref(null);
    const defaults = () => ({
        name: "",
        kind: "regular",
        provider: "",
        installment_count: "",
        installments_paid: 0,
        amount: "",
        due_date: localDate(),
        frequency: "",
        status: "",
        category: "",
        note: "",
        reminder_enabled: true,
        auto_pay_enabled: false,
        auto_pay_account_id: "",
    });
    const form = ref(defaults());
    const summary = ref({
        active_count: 0,
        monthly_total: 0,
        installment_debt: 0,
        installment_count: 0,
        overdue_count: 0,
        auto_pay_attention_count: 0,
    });
    const page = ref(1);
    const lastPage = ref(1);
    const loadError = ref(false);
    async function load(targetPage = 1) {
        loading.value = true;
        loadError.value = false;
        try {
            const { data } = await api.get("/api/bills", {
                params: { page: targetPage, today: localDate() },
            });
            if (data.current_page > data.last_page)
                return await load(data.last_page);
            bills.value = data.data;
            summary.value = data.summary;
            page.value = data.current_page;
            lastPage.value = data.last_page;
        } catch {
            loadError.value = true;
        } finally {
            loading.value = false;
        }
    }
    function add() {
        if (saving.value) return;
        editing.value = null;
        form.value = defaults();
        open.value = true;
    }
    function edit(bill) {
        if (saving.value) return;
        editing.value = bill;
        form.value = {
            ...bill,
            due_date: String(bill.due_date).slice(0, 10),
            auto_pay_enabled: Boolean(bill.auto_pay_enabled),
            auto_pay_account_id: bill.auto_pay_account_id || "",
            kind: bill.kind || "regular",
            provider: bill.provider || "",
            installment_count: bill.installment_count || "",
            installments_paid: bill.installments_paid || 0,
        };
        open.value = true;
    }
    function close() {
        if (!saving.value) open.value = false;
    }
    async function mutate(action, message) {
        if (saving.value) return;
        saving.value = true;
        try {
            await action();
            open.value = false;
            await load(page.value);
            notify.notify({ message });
            return true;
        } catch (error) {
            notify.notify({
                message:
                    error.response?.data?.message ||
                    "Perubahan belum tersimpan. Silakan coba lagi.",
                type: "error",
            });
            return false;
        } finally {
            saving.value = false;
        }
    }
    function save() {
        const payload = {
            ...form.value,
            amount: String(form.value.amount || "0"),
        };
        if (!payload.auto_pay_enabled) payload.auto_pay_account_id = null;
        if (payload.kind === "regular") {
            // Tagihan biasa gak punya tenor: jangan kirim kolom cicilan sama sekali.
            delete payload.installment_count;
            delete payload.installments_paid;
        } else {
            payload.installment_count = Number(payload.installment_count) || null;
            payload.installments_paid = Number(payload.installments_paid) || 0;
        }
        return mutate(
            () =>
                editing.value
                    ? api.put(`/api/bills/${editing.value.id}`, payload)
                    : api.post("/api/bills", payload),
            "Tagihan berhasil disimpan.",
        );
    }
    const paying = ref(null);
    const payForm = ref({ account_id: "", date: localDate() });
    const payableAccounts = () =>
        accounts.value.filter((item) => !item.is_archived);
    function paid(bill) {
        if (saving.value) return;
        paying.value = bill;
        payForm.value = {
            account_id:
                bill.auto_pay_account_id || payableAccounts()[0]?.id || "",
            date: localDate(),
        };
    }
    function closePay() {
        if (!saving.value) paying.value = null;
    }
    async function confirmPaid() {
        const bill = paying.value;
        if (!bill) return;
        const payload = payForm.value.account_id
            ? { account_id: payForm.value.account_id, date: payForm.value.date }
            : {};
        const ok = await mutate(
            () => api.post(`/api/bills/${bill.id}/paid`, payload),
            payload.account_id
                ? "Tagihan lunas dan pengeluarannya tercatat."
                : "Tagihan ditandai lunas tanpa mencatat transaksi.",
        );
        if (!ok) return;
        if (payload.account_id) accountStore.fetchAccounts();
        paying.value = null;
    }
    async function del(bill) {
        if (await askConfirm(`Hapus tagihan ${bill.name}?`))
            return mutate(
                () => api.delete(`/api/bills/${bill.id}`),
                "Tagihan dihapus.",
            );
    }
    function dueLabel(value) {
        return new Date(
            String(value).slice(0, 10) + "T00:00:00",
        ).toLocaleDateString("id-ID", {
            day: "numeric",
            month: "short",
            year: "numeric",
        });
    }
    onMounted(() => {
        load();
        if (!accountStore.accounts.length) accountStore.fetchAccounts();
    });
    return {
        bills,
        accounts,
        loading,
        saving,
        open,
        editing,
        form,
        summary,
        page,
        lastPage,
        loadError,
        load,
        add,
        edit,
        close,
        save,
        paid,
        paying,
        payForm,
        payableAccounts,
        closePay,
        confirmPaid,
        del,
        dueLabel,
    };
}
