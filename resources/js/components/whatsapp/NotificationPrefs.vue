<script setup>
// Pesan WA otomatis; konfirmasi email aktif secara default, sisanya opt-in.
import { ref, watch } from "vue";
import api from "@/lib/axios";
import { useNotificationStore } from "@/stores/notification";

const props = defineProps({ status: { type: Object, required: true } });
const emit = defineEmits(["update"]);
const notify = useNotificationStore();
const saving = ref("");
const prefs = ref({});
watch(
    () => props.status,
    (value) => {
        prefs.value = {
            weekly_recap_enabled: Boolean(value?.weekly_recap_enabled),
            budget_alerts_enabled: Boolean(value?.budget_alerts_enabled),
            due_reminders_enabled: Boolean(value?.due_reminders_enabled),
            email_imports_enabled: Boolean(value?.email_imports_enabled),
        };
    },
    { immediate: true },
);

const options = [
    { key: "weekly_recap_enabled", title: "Rekap mingguan", detail: "Tiap Senin pagi: keluar-masuk minggu lalu, kategori paling boros, tagihan minggu ini." },
    { key: "budget_alerts_enabled", title: "Peringatan anggaran", detail: "Kabarin pas anggaran kepakai 80% dan pas jebol. Sekali aja per anggaran per bulan." },
    { key: "due_reminders_enabled", title: "Pengingat jatuh tempo", detail: "Sehari sebelumnya untuk tagihan dan utang-piutang yang punya tanggal." },
    { key: "email_imports_enabled", title: "Konfirmasi transaksi email", detail: "Transaksi dari email bank dikirim ke sini, tinggal balas 1 buat simpan atau 2 buat abaikan." },
];

async function toggle(key) {
    const next = !prefs.value[key];
    prefs.value[key] = next;
    saving.value = key;
    try {
        const { data } = await api.put("/api/integrations/whatsapp/preferences", { [key]: next });
        emit("update", data.data);
    } catch (error) {
        prefs.value[key] = !next;
        notify.notify({ message: error.response?.data?.message || "Belum berhasil disimpan.", type: "error" });
    } finally {
        saving.value = "";
    }
}
</script>

<template>
    <section class="card wa-prefs" aria-labelledby="wa-prefs-title">
        <div class="card-head">
            <h2 id="wa-prefs-title" class="card-title">Pesan otomatis</h2>
            <span class="card-sub">Rekap, peringatan, dan pengingat mati sampai kamu nyalain</span>
        </div>
        <ul class="list">
            <li v-for="option in options" :key="option.key" class="list-row">
                <span class="list-row-main">
                    <span class="list-row-title">{{ option.title }}</span>
                    <span class="text-xs text-muted">{{ option.detail }}</span>
                </span>
                <button type="button" role="switch" class="wa-switch" :aria-checked="prefs[option.key]" :aria-label="option.title" :disabled="saving === option.key" @click="toggle(option.key)"><i /></button>
            </li>
        </ul>
        <p class="mt-3 text-xs text-faint">Bisa juga dari chat: ketik <b>stop rekap</b>, <b>stop peringatan</b>, <b>stop email</b>, atau <b>stop notif</b>.</p>
    </section>
</template>

<style scoped>
.wa-switch { position: relative; width: 44px; height: 26px; flex: none; border: 0; border-radius: 999px; background: var(--surface-3, var(--line)); cursor: pointer; transition: background 0.15s; }
.wa-switch i { position: absolute; top: 3px; left: 3px; width: 20px; height: 20px; border-radius: 999px; background: var(--ink); transition: transform 0.15s; }
.wa-switch[aria-checked="true"] { background: var(--accent); }
.wa-switch[aria-checked="true"] i { transform: translateX(18px); background: var(--on-accent, #0b0f0c); }
.wa-switch:disabled { opacity: 0.6; }
</style>
