<script setup>
// Teks tagihan/pengingat yang bisa diedit, disalin, atau langsung dibuka di WhatsApp.
import { ref, watch } from "vue";
import { Copy, MessageCircle } from "@lucide/vue";
import Sheet from "@/components/ui/Sheet.vue";
import { savePaymentInfo, savedPaymentInfo, waLink } from "@/utils/whatsapp";
import { useNotificationStore } from "@/stores/notification";

const props = defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, default: "Kirim tagihan" },
    phone: { type: String, default: "" },
    // (paymentInfo) => string | Promise<string>
    build: { type: Function, required: true },
});
const emit = defineEmits(["close"]);
const notify = useNotificationStore();
const text = ref("");
const paymentInfo = ref(savedPaymentInfo());
const loading = ref(false);

async function regenerate() {
    loading.value = true;
    try {
        text.value = await props.build(paymentInfo.value.trim());
    } finally {
        loading.value = false;
    }
}
watch(
    () => props.open,
    (open) => open && regenerate(),
);
function onPaymentInfoChange() {
    savePaymentInfo(paymentInfo.value.trim());
    regenerate();
}
async function copy() {
    try {
        await navigator.clipboard.writeText(text.value);
        notify.notify({ message: "Teksnya udah disalin." });
    } catch {
        notify.notify({ message: "Gagal menyalin. Blok teksnya lalu salin manual ya.", type: "error" });
    }
}
</script>

<template>
    <Sheet :open="open" :title="title" subtitle="Bisa kamu edit dulu sebelum dikirim." @close="emit('close')">
        <div class="grid gap-4">
            <label class="field"><span>Info transfer (disimpan di HP ini)</span>
                <input v-model="paymentInfo" placeholder="BCA 1234567890 a.n. Kamu" @change="onPaymentInfoChange" />
            </label>
            <label class="field"><span>Pesan</span>
                <textarea v-model="text" rows="7" :aria-busy="loading" />
            </label>
        </div>
        <template #footer>
            <button type="button" class="btn btn-secondary" @click="copy"><Copy aria-hidden="true" />Salin</button>
            <a class="btn btn-primary" :href="waLink(phone, text)" target="_blank" rel="noopener"><MessageCircle aria-hidden="true" />Buka WhatsApp</a>
        </template>
    </Sheet>
</template>
