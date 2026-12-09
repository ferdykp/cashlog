<script setup>
import { ref } from "vue";
import { useRouter } from "vue-router";
import { ArrowDownLeft, ArrowLeftRight, ArrowUpRight, Camera } from "@lucide/vue";
import Sheet from "@/components/ui/Sheet.vue";
import ChatInput from "@/components/ui/ChatInput.vue";

defineProps({ open: { type: Boolean, default: false } });
const emit = defineEmits(["close"]);
const router = useRouter();
const text = ref("");
const options = [
    { type: "expense", label: "Pengeluaran", detail: "Uang keluar", icon: ArrowUpRight, tone: "is-out" },
    { type: "income", label: "Pemasukan", detail: "Uang masuk", icon: ArrowDownLeft, tone: "is-in" },
    { type: "transfer", label: "Pindah dompet", detail: "Antar akunmu", icon: ArrowLeftRight, tone: "is-move" },
];

function go(query) {
    emit("close");
    text.value = "";
    router.push({ path: "/transactions/create", query });
}
</script>

<template>
    <Sheet :open="open" title="Mau catat apa?" subtitle="Ketik kayak chat, nanti aku rapikan." @close="emit('close')">
        <div id="quick-action-sheet" class="flex flex-col gap-4">
            <ChatInput v-model="text" placeholder="kopi 28rb pakai gopay" @submit="(q) => go({ q })" />
            <div class="quick-grid">
                <button v-for="option in options" :key="option.type" type="button" class="quick-option" :class="option.tone" @click="go({ type: option.type })">
                    <span class="quick-option-icon"><component :is="option.icon" aria-hidden="true" /></span>
                    <b>{{ option.label }}</b><small>{{ option.detail }}</small>
                </button>
                <router-link to="/scan" class="quick-option is-scan" @click="emit('close')">
                    <span class="quick-option-icon"><Camera aria-hidden="true" /></span>
                    <b>Scan struk</b><small>Foto bukti bayar</small>
                </router-link>
            </div>
        </div>
    </Sheet>
</template>
