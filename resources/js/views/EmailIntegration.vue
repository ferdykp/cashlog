<script setup>
import { askConfirm } from "@/composables/useConfirm";
import { computed, onMounted, onUnmounted, reactive, ref } from "vue";
import { useRoute } from "vue-router";
import MoneyInput from "@/components/MoneyInput.vue";
import {
    AlertCircle,
    ArrowLeft,
    Check,
    CheckCircle2,
    Clock3,
    ExternalLink,
    Loader2,
    Mail,
    Pencil,
    RefreshCw,
    ShieldCheck,
    Trash2,
    Unplug,
} from "@lucide/vue";
import api from "@/lib/axios";
import { useNotificationStore } from "@/stores/notification";

const route = useRoute();
const notify = useNotificationStore();
const loading = ref(true);
const busyId = ref(null);
const error = ref("");
const status = ref({
    connections: [],
    pending_count: 0,
    configured: false,
    push_enabled: false,
    ai_available: false,
});
const imports = ref([]);
const accounts = ref([]);
const drafts = reactive({});
const mappingForm = reactive({
    connection_id: "",
    bank_code: "bca",
    account_id: "",
    last_four: "",
});
const editingMappingId = ref(null);
let inboxRefreshTimer = null;
let inboxRefreshInFlight = false;

const bankOptions = [
    { value: "bca", label: "BCA" },
    { value: "mandiri", label: "Mandiri" },
    { value: "blu", label: "blu" },
    { value: "seabank", label: "SeaBank" },
];
const activeConnections = computed(() => status.value.connections || []);

function aiEnabledFor(item) {
    return (
        status.value.ai_available &&
        activeConnections.value.find(
            (connection) =>
                Number(connection.id) === Number(item.connection_id),
        )?.ai_enabled
    );
}

function messageFromError(err) {
    return (
        err?.response?.data?.message ||
        err?.message ||
        "Terjadi kesalahan. Coba lagi."
    );
}

function currency(value) {
    const amount = Number(value || 0);
    return new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        maximumFractionDigits: 0,
    }).format(amount);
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

function dateLabel(value) {
    if (!value) return "Tanggal belum terbaca";
    return new Intl.DateTimeFormat("id-ID", { dateStyle: "medium" }).format(
        new Date(`${value}T00:00:00`),
    );
}

function draftFor(item) {
    if (!drafts[item.id]) {
        const connection = activeConnections.value.find(
            (connection) =>
                Number(connection.id) === Number(item.connection_id),
        );
        const mappings = connection?.mappings || [];
        const existing = mappings.find(
            (mapping) => mapping.bank_code === item.bank_code,
        );
        const counterpartyMappings = mappings.filter(
            (mapping) =>
                mapping.bank_code ===
                String(item.counterparty_bank_code || "").toLowerCase(),
        );
        const exactCounterpartyMapping = item.counterparty_last_four
            ? counterpartyMappings.find(
                  (mapping) =>
                      mapping.last_four === item.counterparty_last_four,
              )
            : null;
        const mappedCounterpartyAccountId = exactCounterpartyMapping
            ? String(exactCounterpartyMapping.account_id)
            : "";
        const sourceAccountId = item.account_id || existing?.account_id;
        const relatedAccountId =
            mappedCounterpartyAccountId &&
            mappedCounterpartyAccountId !== String(sourceAccountId || "")
                ? mappedCounterpartyAccountId
                : "";
        const type =
            item.method === "transfer" && !relatedAccountId
                ? item.direction === "outgoing"
                    ? "expense"
                    : item.direction === "incoming"
                      ? "income"
                      : item.type || ""
                : item.type || "";

        drafts[item.id] = {
            account_id: item.account_id
                ? String(item.account_id)
                : existing?.account_id
                  ? String(existing.account_id)
                  : "",
            related_account_id: relatedAccountId
                ? String(relatedAccountId)
                : "",
            direction: ["incoming", "outgoing"].includes(item.direction)
                ? item.direction
                : "",
            type,
            amount: item.amount || "",
            date: item.date || "",
            note: item.note || "",
        };
    }
    return drafts[item.id];
}

function reviewReason(item) {
    const draft = draftFor(item);

    if (item.method === "transfer" && draft.type === "expense") {
        return "Transfer keluar ke rekening pihak lain; diklasifikasikan sebagai pengeluaran.";
    }

    if (item.method === "transfer" && draft.type === "income") {
        return "Transfer masuk dari rekening lain; diklasifikasikan sebagai pemasukan.";
    }

    return item.reason;
}

async function load() {
    loading.value = true;
    error.value = "";
    try {
        const [statusResponse, importResponse, accountResponse] =
            await Promise.all([
                api.get("/api/integrations/email"),
                api.get("/api/integrations/email/imports"),
                api.get("/api/accounts"),
            ]);
        status.value = statusResponse.data?.data || status.value;
        imports.value = importResponse.data?.data || [];
        accounts.value = (accountResponse.data?.data || []).filter(
            (account) => !account.is_archived,
        );
        if (!mappingForm.connection_id && activeConnections.value.length)
            mappingForm.connection_id = String(activeConnections.value[0].id);
    } catch (err) {
        error.value = messageFromError(err);
    } finally {
        loading.value = false;
    }
}

async function saveMapping(connectionId, bankCode, accountId, lastFour) {
    await api.put(`/api/integrations/email/${connectionId}/mappings`, {
        bank_code: bankCode,
        account_id: Number(accountId),
        last_four: lastFour || null,
    });
}

async function addMapping() {
    if (!mappingForm.connection_id || !mappingForm.account_id) return;
    busyId.value = "mapping";
    try {
        const payload = {
            bank_code: mappingForm.bank_code,
            account_id: Number(mappingForm.account_id),
            last_four: mappingForm.last_four || null,
        };
        if (editingMappingId.value) {
            await api.put(
                `/api/integrations/email/mappings/${editingMappingId.value}`,
                payload,
            );
        } else {
            await saveMapping(
                mappingForm.connection_id,
                mappingForm.bank_code,
                mappingForm.account_id,
                mappingForm.last_four,
            );
        }
        notify.notify({
            message: editingMappingId.value
                ? "Pemetaan akun diperbarui."
                : "Pemetaan akun email tersimpan.",
            type: "success",
        });
        resetMappingForm();
        await load();
    } catch (err) {
        notify.notify({ message: messageFromError(err), type: "error" });
    } finally {
        busyId.value = null;
    }
}

function editMapping(connection, mapping) {
    editingMappingId.value = mapping.id;
    mappingForm.connection_id = String(connection.id);
    mappingForm.bank_code = mapping.bank_code;
    mappingForm.account_id = String(mapping.account_id);
    mappingForm.last_four = mapping.last_four || "";
    document.querySelector("#email-mapping-bank")?.focus();
}

function cancelMappingEdit() {
    resetMappingForm();
}

function resetMappingForm() {
    editingMappingId.value = null;
    mappingForm.bank_code = "bca";
    mappingForm.account_id = "";
    mappingForm.last_four = "";
}

async function deleteMapping(mapping) {
    const accountName = mapping.account_name || "Akun dihapus";
    if (
        !await askConfirm(
            `Hapus pemetaan ${mapping.bank_code.toUpperCase()} → ${accountName}? Transaksi yang sudah dicatat tidak berubah.`,
        )
    ) {
        return;
    }

    busyId.value = `mapping-${mapping.id}`;
    try {
        await api.delete(`/api/integrations/email/mappings/${mapping.id}`);
        if (editingMappingId.value === mapping.id) cancelMappingEdit();
        notify.notify({
            message: "Pemetaan akun dihapus.",
            type: "success",
        });
        await load();
    } catch (err) {
        notify.notify({ message: messageFromError(err), type: "error" });
    } finally {
        busyId.value = null;
    }
}

async function updateAiPreference(connection) {
    busyId.value = `ai-setting-${connection.id}`;
    try {
        await api.put(`/api/integrations/email/${connection.id}/ai`, {
            enabled: !connection.ai_enabled,
        });
        notify.notify({
            message: connection.ai_enabled
                ? "Bantuan Gemini dinonaktifkan."
                : "Bantuan Gemini diaktifkan.",
            type: "success",
        });
        await load();
    } catch (err) {
        notify.notify({ message: messageFromError(err), type: "error" });
    } finally {
        busyId.value = null;
    }
}

async function syncConnection(connection) {
    const actionId = `sync-${connection.id}`;
    busyId.value = actionId;
    try {
        const response = await api.post(
            `/api/integrations/email/${connection.id}/sync`,
        );
        notify.notify({
            message:
                response.data?.message ||
                "Permintaan sinkronisasi dikirim. Email baru akan muncul setelah diproses.",
            type: "success",
        });
    } catch (err) {
        notify.notify({ message: messageFromError(err), type: "error" });
    } finally {
        busyId.value = null;
    }
}

async function confirmImport(item) {
    const draft = draftFor(item);
    if (
        !draft.account_id ||
        !draft.type ||
        !draft.amount ||
        !draft.date ||
        (draft.type === "transfer" && !draft.related_account_id) ||
        (draft.type === "transfer" && !draft.direction)
    ) {
        notify.notify({
            message:
                "Lengkapi akun, jenis, nominal, tanggal, arah, dan akun pasangan untuk transfer.",
            type: "error",
        });
        return;
    }
    busyId.value = item.id;
    try {
        await api.post(`/api/integrations/email/imports/${item.id}/confirm`, {
            account_id: Number(draft.account_id),
            related_account_id: draft.related_account_id
                ? Number(draft.related_account_id)
                : null,
            direction: draft.type === "transfer" ? draft.direction : null,
            type: draft.type,
            amount: draft.amount,
            date: draft.date,
            note: draft.note,
        });
        notify.notify({
            message: "Transaksi berhasil dicatat.",
            type: "success",
        });
        await load();
    } catch (err) {
        notify.notify({ message: messageFromError(err), type: "error" });
    } finally {
        busyId.value = null;
    }
}

async function ignoreImport(item) {
    busyId.value = item.id;
    try {
        await api.post(`/api/integrations/email/imports/${item.id}/ignore`);
        notify.notify({ message: "Email diabaikan.", type: "success" });
        await load();
    } catch (err) {
        notify.notify({ message: messageFromError(err), type: "error" });
    } finally {
        busyId.value = null;
    }
}

async function reanalyzeImport(item) {
    busyId.value = `ai-${item.id}`;
    try {
        await api.post(`/api/integrations/email/imports/${item.id}/reanalyze`);
        delete drafts[item.id];
        notify.notify({
            message: "Saran Gemini diperbarui. Periksa sebelum mencatat.",
            type: "success",
        });
        await load();
    } catch (err) {
        notify.notify({ message: messageFromError(err), type: "error" });
    } finally {
        busyId.value = null;
    }
}

async function disconnect(connection) {
    if (
        !await askConfirm(
            `Putuskan koneksi ${connection.email}? Transaksi yang sudah dicatat tetap tersimpan.`,
        )
    )
        return;
    busyId.value = `disconnect-${connection.id}`;
    try {
        await api.delete(`/api/integrations/email/${connection.id}`);
        notify.notify({ message: "Koneksi email diputus.", type: "success" });
        await load();
    } catch (err) {
        notify.notify({ message: messageFromError(err), type: "error" });
    } finally {
        busyId.value = null;
    }
}

function refresh() {
    load();
}

async function refreshInbox() {
    if (inboxRefreshInFlight || document.visibilityState !== "visible") return;
    inboxRefreshInFlight = true;
    try {
        const [statusResponse, importResponse] = await Promise.all([
            api.get("/api/integrations/email"),
            api.get("/api/integrations/email/imports"),
        ]);
        status.value = statusResponse.data?.data || status.value;
        imports.value = importResponse.data?.data || imports.value;
    } catch {
        // Keep the last successful view; the manual refresh can show errors.
    } finally {
        inboxRefreshInFlight = false;
    }
}

onMounted(async () => {
    await load();
    inboxRefreshTimer = window.setInterval(refreshInbox, 15000);
    if (route.query.email === "connected")
        notify.notify({
            message: "Gmail berhasil dihubungkan.",
            type: "success",
        });
    if (
        ["failed", "invalid-state", "refresh-token-required"].includes(
            route.query.email,
        )
    ) {
        notify.notify({
            message:
                "Gmail belum dapat dihubungkan. Periksa konfigurasi OAuth lalu coba lagi.",
            type: "error",
        });
    }
});

onUnmounted(() => {
    if (inboxRefreshTimer) window.clearInterval(inboxRefreshTimer);
});
</script>

<template>
    <div class="app-page page-shell space-y-6 font-body">
        <div class="flex items-start justify-between gap-4">
            <div>
                <router-link
                    to="/settings"
                    class="inline-flex items-center gap-1 text-xs font-semibold text-ink-500 hover:text-violet-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-violet-600"
                >
                    <ArrowLeft class="w-4 h-4" /> Pengaturan
                </router-link>
                <h1
                    class="mt-3 font-display text-2xl md:text-3xl font-bold text-ink-900"
                >
                    Integrasi email
                </h1>
                <p class="mt-1 text-sm text-ink-600">
                    Hubungkan Gmail pribadi untuk mengimpor notifikasi transaksi
                    ke antrean tinjauan.
                </p>
            </div>
            <button
                type="button"
                @click="refresh"
                :disabled="loading"
                class="min-h-11 min-w-11 rounded-xl border border-line-200 bg-paper-0 text-ink-600 flex items-center justify-center hover:bg-violet-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-violet-600 disabled:opacity-50"
                aria-label="Muat ulang status email"
            >
                <RefreshCw
                    class="w-4 h-4"
                    :class="loading ? 'animate-spin' : ''"
                />
            </button>
        </div>

        <section
            class="rounded-2xl border border-sky-200 bg-sky-50 p-4 sm:p-5 flex gap-3"
            aria-label="Informasi izin Gmail"
        >
            <ShieldCheck class="w-5 h-5 text-sky-700 shrink-0 mt-0.5" />
            <div>
                <h2 class="font-semibold text-sm text-ink-900">
                    Izin hanya untuk membaca
                </h2>
                <p class="text-xs sm:text-sm text-ink-600 mt-1 leading-relaxed">
                    Ledger membaca email dari pengirim bank yang diizinkan untuk
                    menemukan transaksi. Isi email mentah tidak disimpan.
                    <template v-if="status.ai_available">
                        Potongan teks transaksi yang disamarkan dapat dikirim ke
                        Gemini jika bantuan diaktifkan untuk Gmail ini; tetap
                        periksa sebelum dicatat.
                    </template>
                    Semua hasil masuk ke tinjauan sebelum saldo berubah. Gmail
                    yang dihubungkan boleh berbeda dari email login Ledger.
                </p>
                <p
                    v-if="!status.ai_available"
                    class="text-xs text-amber-800 mt-2"
                >
                    Gemini belum dikonfigurasi di server. Klasifikasi berbasis
                    aturan bank tetap berjalan.
                </p>
            </div>
        </section>

        <div
            v-if="error"
            role="alert"
            class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700 flex gap-2"
        >
            <AlertCircle class="w-5 h-5 shrink-0" /> {{ error }}
        </div>

        <section
            class="bg-paper-0 border border-line-200 rounded-3xl p-5 sm:p-6 shadow-soft space-y-4"
        >
            <div
                class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"
            >
                <div>
                    <h2 class="font-display font-bold text-base text-ink-900">
                        Kotak masuk terhubung
                    </h2>
                    <p class="text-xs text-ink-500 mt-1">
                        {{ activeConnections.length }} Gmail terhubung ·
                        {{ status.pending_count || 0 }} transaksi menunggu
                        tinjauan
                    </p>
                </div>
                <a
                    v-if="status.configured"
                    href="/auth/gmail/redirect"
                    class="min-h-11 px-4 rounded-xl bg-violet-600 hover:bg-violet-700 text-white text-sm font-bold inline-flex items-center justify-center gap-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-violet-600"
                >
                    <Mail class="w-4 h-4" /> Hubungkan Gmail
                    <ExternalLink class="w-3.5 h-3.5" />
                </a>
                <span
                    v-else
                    class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2"
                    >Integrasi Gmail belum tersedia. Admin perlu menyelesaikan
                    verifikasi dan konfigurasi keamanan lebih dulu.</span
                >
            </div>

            <div
                v-if="loading"
                class="py-8 flex justify-center text-violet-600"
            >
                <Loader2 class="w-6 h-6 animate-spin" />
            </div>
            <div
                v-else-if="!activeConnections.length"
                class="rounded-2xl border border-dashed border-line-200 bg-paper-50 p-6 text-center"
            >
                <Mail class="w-8 h-8 text-ink-300 mx-auto" />
                <p class="text-sm font-semibold text-ink-800 mt-3">
                    Belum ada Gmail yang terhubung
                </p>
                <p class="text-xs text-ink-500 mt-1">
                    Hubungkan alamat yang menerima notifikasi transaksi dari
                    bank.
                </p>
            </div>
            <article
                v-for="connection in activeConnections"
                :key="connection.id"
                class="rounded-2xl border border-line-200 p-4 sm:p-5 space-y-4"
            >
                <div
                    class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3"
                >
                    <div class="flex items-center gap-3 min-w-0">
                        <div
                            class="w-10 h-10 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0"
                        >
                            <Mail class="w-5 h-5" />
                        </div>
                        <div class="min-w-0">
                            <p class="text-sm font-bold text-ink-900 truncate">
                                {{ connection.email }}
                            </p>
                            <p
                                class="text-xs mt-0.5"
                                :class="
                                    connection.status === 'connected'
                                        ? 'text-emerald-700'
                                        : 'text-amber-700'
                                "
                            >
                                {{
                                    connection.status === "connected"
                                        ? "Terhubung"
                                        : connection.status === "reauthorize"
                                          ? "Perlu hubungkan ulang"
                                          : "Sinkronisasi bermasalah"
                                }}
                                <span v-if="connection.last_sync_at">
                                    · terakhir
                                    {{
                                        new Date(
                                            connection.last_sync_at,
                                        ).toLocaleString("id-ID")
                                    }}</span
                                >
                            </p>
                        </div>
                    </div>
                    <div
                        class="flex flex-wrap items-center gap-2 self-end sm:self-auto"
                    >
                        <button
                            type="button"
                            @click="syncConnection(connection)"
                            :disabled="
                                busyId === `sync-${connection.id}` ||
                                connection.status === 'reauthorize'
                            "
                            class="min-h-10 px-3 rounded-lg border border-line-200 text-ink-600 hover:bg-paper-50 text-xs font-semibold flex items-center gap-1.5 disabled:opacity-50"
                        >
                            <Loader2
                                v-if="busyId === `sync-${connection.id}`"
                                class="w-4 h-4 animate-spin"
                            />
                            <RefreshCw v-else class="w-4 h-4" />
                            {{
                                busyId === `sync-${connection.id}`
                                    ? "Mengirim..."
                                    : "Sinkronkan sekarang"
                            }}
                        </button>
                        <button
                            v-if="status.ai_available"
                            type="button"
                            @click="updateAiPreference(connection)"
                            :disabled="busyId === `ai-setting-${connection.id}`"
                            class="min-h-10 px-3 rounded-lg border text-xs font-semibold disabled:opacity-50"
                            :class="
                                connection.ai_enabled
                                    ? 'border-violet-200 bg-violet-50 text-violet-800'
                                    : 'border-line-200 text-ink-600 hover:bg-paper-50'
                            "
                        >
                            {{
                                connection.ai_enabled
                                    ? "Matikan Gemini"
                                    : "Aktifkan Gemini"
                            }}
                        </button>
                        <a
                            v-if="connection.status === 'reauthorize'"
                            href="/auth/gmail/redirect"
                            class="min-h-10 px-3 rounded-lg bg-amber-100 text-amber-800 text-xs font-bold flex items-center"
                            >Hubungkan ulang</a
                        >
                        <button
                            type="button"
                            @click="disconnect(connection)"
                            :disabled="busyId === `disconnect-${connection.id}`"
                            class="min-h-10 px-3 rounded-lg border border-line-200 text-ink-500 hover:text-rose-700 hover:border-rose-200 text-xs font-semibold flex items-center gap-1.5 disabled:opacity-50"
                        >
                            <Unplug class="w-4 h-4" /> Putuskan
                        </button>
                    </div>
                </div>
                <p
                    v-if="connection.last_error"
                    class="text-xs text-amber-800 bg-amber-50 border border-amber-100 rounded-lg p-3"
                >
                    {{ connection.last_error }}
                </p>
                <div
                    v-if="connection.mappings?.length"
                    class="space-y-2 border-t border-line-100 pt-4"
                >
                    <p
                        class="text-[11px] font-bold uppercase tracking-wide text-ink-400"
                    >
                        Pemetaan akun
                    </p>
                    <div
                        v-for="mapping in connection.mappings"
                        :key="mapping.id"
                        class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 rounded-xl bg-paper-50 px-3 py-3"
                    >
                        <p class="text-xs font-semibold text-ink-800">
                            {{ mapping.bank_code.toUpperCase() }}
                            {{
                                mapping.last_four
                                    ? `****${mapping.last_four}`
                                    : ""
                            }}
                            → {{ mapping.account_name || "Akun dihapus" }}
                        </p>
                        <div
                            class="flex items-center gap-2 self-end sm:self-auto"
                        >
                            <button
                                type="button"
                                @click="editMapping(connection, mapping)"
                                :disabled="busyId === `mapping-${mapping.id}`"
                                :aria-label="`Edit pemetaan ${mapping.bank_code.toUpperCase()}`"
                                title="Edit pemetaan"
                                class="min-h-11 min-w-11 rounded-lg border border-line-200 text-ink-600 flex items-center justify-center hover:bg-paper-0 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-violet-600 disabled:opacity-50"
                            >
                                <Pencil class="w-4 h-4" />
                            </button>
                            <button
                                type="button"
                                @click="deleteMapping(mapping)"
                                :disabled="busyId === `mapping-${mapping.id}`"
                                :aria-label="`Hapus pemetaan ${mapping.bank_code.toUpperCase()}`"
                                title="Hapus pemetaan"
                                class="min-h-11 min-w-11 rounded-lg border border-line-200 text-ink-500 flex items-center justify-center hover:border-rose-200 hover:bg-rose-50 hover:text-rose-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-600 disabled:opacity-50"
                            >
                                <Loader2
                                    v-if="busyId === `mapping-${mapping.id}`"
                                    class="w-4 h-4 animate-spin"
                                />
                                <Trash2 v-else class="w-4 h-4" />
                            </button>
                        </div>
                    </div>
                </div>
            </article>
        </section>

        <section
            v-if="activeConnections.length"
            class="bg-paper-0 border border-line-200 rounded-3xl p-5 sm:p-6 shadow-soft space-y-4"
        >
            <div>
                <h2 class="font-display font-bold text-base text-ink-900">
                    Hubungkan bank ke wallet Ledger
                </h2>
                <p class="text-xs text-ink-500 mt-1">
                    Hubungkan bank ke wallet Ledger. Empat digit terakhir
                    membantu membedakan beberapa rekening. Jangan masukkan nomor
                    rekening lengkap.
                </p>
            </div>
            <form
                class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3 items-end"
                @submit.prevent="addMapping"
            >
                <label class="space-y-1.5 text-xs font-semibold text-ink-600">
                    Gmail
                    <div class="email-select-wrap">
                        <select
                            v-model="mappingForm.connection_id"
                            required
                            :disabled="!!editingMappingId"
                            class="email-select w-full h-11 rounded-xl border border-line-200 bg-paper-0 px-3 text-sm text-ink-900 focus:border-violet-600 focus:outline-none"
                        >
                            <option
                                v-for="connection in activeConnections"
                                :key="connection.id"
                                :value="String(connection.id)"
                            >
                                {{ connection.email }}
                            </option>
                        </select>
                    </div>
                </label>
                <label class="space-y-1.5 text-xs font-semibold text-ink-600">
                    Bank
                    <div class="email-select-wrap">
                        <select
                            id="email-mapping-bank"
                            v-model="mappingForm.bank_code"
                            required
                            class="email-select w-full h-11 rounded-xl border border-line-200 bg-paper-0 px-3 text-sm text-ink-900 focus:border-violet-600 focus:outline-none"
                        >
                            <option
                                v-for="bank in bankOptions"
                                :key="bank.value"
                                :value="bank.value"
                            >
                                {{ bank.label }}
                            </option>
                        </select>
                    </div>
                </label>
                <label class="space-y-1.5 text-xs font-semibold text-ink-600">
                    Akun Cashlog
                    <div class="email-select-wrap">
                        <select
                            v-model="mappingForm.account_id"
                            required
                            class="email-select w-full h-11 rounded-xl border border-line-200 bg-paper-0 px-3 text-sm text-ink-900 focus:border-violet-600 focus:outline-none"
                        >
                            <option value="" disabled>Pilih akun</option>
                            <option
                                v-for="account in accounts"
                                :key="account.id"
                                :value="String(account.id)"
                            >
                                {{ account.name
                                }}{{
                                    providerLabel(account.provider)
                                        ? ` · ${providerLabel(account.provider)}`
                                        : ""
                                }}
                            </option>
                        </select>
                    </div>
                </label>
                <label class="space-y-1.5 text-xs font-semibold text-ink-600">
                    4 digit terakhir (opsional)
                    <input
                        v-model="mappingForm.last_four"
                        inputmode="numeric"
                        pattern="[0-9]{4}"
                        maxlength="4"
                        placeholder="Contoh: 0432"
                        class="w-full h-11 rounded-xl border border-line-200 bg-paper-0 px-3 text-sm text-ink-900 focus:border-violet-600 focus:outline-none"
                    />
                </label>
                <div class="sm:col-span-2 lg:col-span-3 flex gap-2">
                    <button
                        type="submit"
                        :disabled="busyId === 'mapping' || !accounts.length"
                        class="flex-1 min-h-11 px-4 rounded-xl border border-violet-200 bg-violet-50 text-violet-800 text-sm font-bold flex items-center justify-center gap-2 hover:bg-violet-100 disabled:opacity-50"
                    >
                        <Loader2
                            v-if="busyId === 'mapping'"
                            class="w-4 h-4 animate-spin"
                        /><Check v-else class="w-4 h-4" />
                        {{
                            editingMappingId
                                ? "Simpan perubahan"
                                : "Simpan pemetaan"
                        }}
                    </button>
                    <button
                        v-if="editingMappingId"
                        type="button"
                        @click="cancelMappingEdit"
                        class="min-h-11 px-4 rounded-xl border border-line-200 text-ink-600 text-sm font-semibold hover:bg-paper-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-violet-600"
                    >
                        Batal
                    </button>
                </div>
            </form>
        </section>

        <section
            v-if="activeConnections.length"
            class="bg-paper-0 border border-line-200 rounded-3xl p-5 sm:p-6 shadow-soft space-y-4"
        >
            <div class="flex items-center justify-between gap-3">
                <div>
                    <h2 class="font-display font-bold text-base text-ink-900">
                        Perlu ditinjau
                    </h2>
                    <p class="text-xs text-ink-500 mt-1">
                        Pastikan nominal, arah transaksi, tanggal, dan akun
                        benar sebelum saldo berubah.
                    </p>
                    <p
                        v-if="
                            status.ai_available &&
                            !activeConnections.some(
                                (connection) => connection.ai_enabled,
                            )
                        "
                        class="text-xs text-amber-700 mt-2"
                    >
                        Gemini tersedia. Aktifkan bantuan per Gmail di kartu
                        kotak masuk jika ingin memakai saran AI.
                    </p>
                </div>
                <span
                    class="min-w-8 h-8 px-2 rounded-full bg-amber-100 text-amber-800 text-xs font-bold flex items-center justify-center"
                    role="status"
                    aria-atomic="true"
                    >{{ imports.length }}</span
                >
            </div>
            <div
                v-if="!imports.length"
                class="rounded-2xl border border-dashed border-line-200 p-6 text-center"
            >
                <CheckCircle2 class="w-7 h-7 text-emerald-600 mx-auto" />
                <p class="text-sm font-semibold text-ink-800 mt-2">
                    Tidak ada transaksi yang menunggu
                </p>
            </div>
            <article
                v-for="item in imports"
                :key="item.id"
                class="rounded-2xl border border-line-200 p-4 sm:p-5 space-y-4"
            >
                <div
                    class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3"
                >
                    <div>
                        <p class="text-sm font-bold text-ink-900">
                            {{ item.bank_name || "Bank belum dikenali" }}
                        </p>
                        <p class="text-xs text-ink-500 mt-1">
                            {{ item.email }} · {{ dateLabel(item.date) }}
                        </p>
                        <p
                            v-if="reviewReason(item)"
                            class="text-xs text-amber-800 mt-2 flex items-center gap-1.5"
                        >
                            <AlertCircle class="w-3.5 h-3.5" />{{
                                reviewReason(item)
                            }}
                        </p>
                        <p
                            v-if="item.ai_reason"
                            class="text-xs text-violet-800 mt-2 rounded-lg bg-violet-50 border border-violet-100 p-2"
                        >
                            Saran Gemini<span
                                v-if="item.ai_confidence !== null"
                            >
                                ·
                                {{
                                    Math.round(
                                        Number(item.ai_confidence) * 100,
                                    )
                                }}% yakin</span
                            >: {{ item.ai_reason }}
                        </p>
                        <p
                            v-if="item.possible_duplicate_status"
                            class="text-xs text-amber-900 mt-2 rounded-lg bg-amber-50 border border-amber-200 p-2"
                        >
                            <AlertCircle class="w-3.5 h-3.5 inline mr-1" />
                            Ada email
                            {{
                                providerLabel(item.possible_duplicate_bank) ||
                                item.possible_duplicate_bank
                            }}
                            dengan arah berlawanan, tanggal dan nominal sama.
                            Mungkin notifikasi transfer yang sama<span
                                v-if="
                                    item.possible_duplicate_status === 'posted'
                                "
                            >
                                dan sudah dicatat</span
                            >; periksa sebelum mencatat lagi.
                        </p>
                        <p
                            v-if="
                                item.counterparty_name ||
                                item.counterparty_bank_code
                            "
                            class="text-xs text-ink-500 mt-2"
                        >
                            Lawan transaksi:
                            {{ item.counterparty_name || "nama tidak terbaca" }}
                            <span v-if="item.counterparty_bank_code">
                                ·
                                {{
                                    providerLabel(
                                        item.counterparty_bank_code,
                                    ) || item.counterparty_bank_code
                                }}
                            </span>
                            <span v-if="item.counterparty_last_four">
                                · ****{{ item.counterparty_last_four }}
                            </span>
                        </p>
                    </div>
                    <div class="sm:text-right">
                        <p class="text-lg font-bold text-ink-900">
                            {{
                                item.amount
                                    ? currency(item.amount)
                                    : "Nominal belum terbaca"
                            }}
                        </p>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <label class="space-y-1 text-xs font-semibold text-ink-600"
                        >{{
                            draftFor(item).type === "transfer" &&
                            draftFor(item).direction === "incoming"
                                ? "Akun tujuan"
                                : "Akun transaksi"
                        }}
                        <div class="email-select-wrap">
                            <select
                                v-model="draftFor(item).account_id"
                                class="email-select w-full h-11 rounded-xl border border-line-200 bg-paper-0 px-3 text-sm text-ink-900 focus:border-violet-600 focus:outline-none"
                            >
                                <option value="" disabled>Pilih akun</option>
                                <option
                                    v-for="account in accounts"
                                    :key="account.id"
                                    :value="String(account.id)"
                                >
                                    {{ account.name }}
                                </option>
                            </select>
                        </div>
                    </label>
                    <label class="space-y-1 text-xs font-semibold text-ink-600"
                        >Jenis
                        <div class="email-select-wrap">
                            <select
                                v-model="draftFor(item).type"
                                class="email-select w-full h-11 rounded-xl border border-line-200 bg-paper-0 px-3 text-sm text-ink-900 focus:border-violet-600 focus:outline-none"
                            >
                                <option value="">Pilih jenis</option>
                                <option value="expense">Pengeluaran</option>
                                <option value="income">Pemasukan</option>
                                <option value="transfer">
                                    Transfer antar akun
                                </option>
                            </select>
                        </div>
                    </label>
                    <label
                        v-if="draftFor(item).type === 'transfer'"
                        class="space-y-1 text-xs font-semibold text-ink-600"
                        >{{
                            draftFor(item).direction === "incoming"
                                ? "Akun asal"
                                : "Akun tujuan"
                        }}
                        <div class="email-select-wrap">
                            <select
                                v-model="draftFor(item).related_account_id"
                                class="email-select w-full h-11 rounded-xl border border-line-200 bg-paper-0 px-3 text-sm text-ink-900 focus:border-violet-600 focus:outline-none"
                            >
                                <option value="" disabled>
                                    Pilih akun tujuan
                                </option>
                                <option
                                    v-for="account in accounts.filter(
                                        (account) =>
                                            String(account.id) !==
                                            draftFor(item).account_id,
                                    )"
                                    :key="account.id"
                                    :value="String(account.id)"
                                >
                                    {{ account.name }}
                                </option>
                            </select>
                        </div>
                    </label>
                    <label
                        v-if="
                            draftFor(item).type === 'transfer' &&
                            !draftFor(item).direction
                        "
                        class="space-y-1 text-xs font-semibold text-ink-600"
                        >Arah transfer
                        <div class="email-select-wrap">
                            <select
                                v-model="draftFor(item).direction"
                                class="email-select w-full h-11 rounded-xl border border-line-200 bg-paper-0 px-3 text-sm text-ink-900 focus:border-violet-600 focus:outline-none"
                            >
                                <option value="">Pilih arah</option>
                                <option value="incoming">
                                    Dana masuk ke akun transaksi
                                </option>
                                <option value="outgoing">
                                    Dana keluar dari akun transaksi
                                </option>
                            </select>
                        </div>
                    </label>
                    <label class="space-y-1 text-xs font-semibold text-ink-600"
                        >Nominal
                        <MoneyInput
                            v-model="draftFor(item).amount"
                            :min="1"
                            :step="0.01"
                            class="w-full h-11 rounded-xl border border-line-200 bg-paper-0 px-3 text-sm text-ink-900 focus:border-violet-600 focus:outline-none"
                        />
                    </label>
                    <label class="space-y-1 text-xs font-semibold text-ink-600"
                        >Tanggal
                        <input
                            v-model="draftFor(item).date"
                            type="date"
                            class="w-full h-11 rounded-xl border border-line-200 bg-paper-0 px-3 text-sm text-ink-900 focus:border-violet-600 focus:outline-none"
                        />
                    </label>
                    <label
                        class="sm:col-span-2 space-y-1 text-xs font-semibold text-ink-600"
                        >Catatan
                        <input
                            v-model="draftFor(item).note"
                            maxlength="500"
                            class="w-full h-11 rounded-xl border border-line-200 bg-paper-0 px-3 text-sm text-ink-900 focus:border-violet-600 focus:outline-none"
                        />
                    </label>
                </div>
                <div
                    class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2 border-t border-line-100 pt-3"
                >
                    <button
                        v-if="aiEnabledFor(item)"
                        type="button"
                        @click="reanalyzeImport(item)"
                        :disabled="
                            busyId === `ai-${item.id}` || busyId === item.id
                        "
                        class="min-h-11 px-4 rounded-xl border border-violet-200 bg-violet-50 text-violet-800 text-sm font-semibold hover:bg-violet-100 disabled:opacity-50"
                    >
                        <Loader2
                            v-if="busyId === `ai-${item.id}`"
                            class="w-4 h-4 inline animate-spin mr-1"
                        />
                        {{
                            item.ai_reason
                                ? "Analisis ulang dengan Gemini"
                                : "Analisis dengan Gemini"
                        }}
                    </button>
                    <button
                        type="button"
                        @click="ignoreImport(item)"
                        :disabled="busyId === item.id"
                        class="min-h-11 px-4 rounded-xl border border-line-200 text-ink-600 text-sm font-semibold hover:bg-paper-50 disabled:opacity-50"
                    >
                        Abaikan
                    </button>
                    <button
                        type="button"
                        @click="confirmImport(item)"
                        :disabled="busyId === item.id"
                        class="min-h-11 px-4 rounded-xl bg-violet-600 hover:bg-violet-700 text-white text-sm font-bold flex items-center justify-center gap-2 disabled:opacity-50"
                    >
                        <Loader2
                            v-if="busyId === item.id"
                            class="w-4 h-4 animate-spin"
                        /><Check v-else class="w-4 h-4" /> Catat transaksi
                    </button>
                </div>
            </article>
        </section>

        <section
            class="rounded-2xl border border-line-200 bg-paper-50 p-4 text-xs text-ink-500 leading-relaxed flex gap-2"
        >
            <Clock3 class="w-4 h-4 shrink-0 mt-0.5" />
            <p v-if="status.push_enabled">
                Push Gmail aktif. Email baru memicu sinkronisasi otomatis dan
                antrean diperbarui di halaman ini setiap 15 detik. Sinkronisasi
                berkala setiap 1 menit tetap menjadi cadangan.
            </p>
            <p v-else>
                Push Gmail belum aktif. Saat ini sinkronisasi berjalan setiap 1
                menit; aktifkan Cloud Pub/Sub agar email baru memicu proses
                otomatis. Antrean di halaman ini diperbarui setiap 15 detik.
            </p>
        </section>
    </div>
</template>

<style scoped>
.email-select-wrap {
    position: relative;
}

.email-select-wrap::after {
    position: absolute;
    top: 50%;
    right: 1rem;
    width: 0.5rem;
    height: 0.5rem;
    border-right: 1.5px solid var(--color-ink-500);
    border-bottom: 1.5px solid var(--color-ink-500);
    content: "";
    pointer-events: none;
    transform: translateY(-70%) rotate(45deg);
}

.email-select-wrap .email-select {
    -webkit-appearance: none !important;
    appearance: none !important;
    background-image: none !important;
    padding-right: 2.75rem !important;
}
</style>
