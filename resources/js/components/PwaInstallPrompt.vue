<!-- resources/js/components/PwaInstallPrompt.vue -->
<script setup>
import { ref, onMounted } from "vue";
import { Download, X } from "@lucide/vue";
import BrandMark from "@/components/BrandMark.vue";

const deferredPrompt = ref(null);
const showPrompt = ref(false);

onMounted(() => {
    window.addEventListener("beforeinstallprompt", (e) => {
        e.preventDefault();
        deferredPrompt.value = e;
        showPrompt.value = localStorage.getItem("ledger:pwa-dismissed") !== "1";
    });
});

async function installPwa() {
    if (!deferredPrompt.value) return;
    deferredPrompt.value.prompt();
    const { outcome } = await deferredPrompt.value.userChoice;
    if (outcome === "accepted") showPrompt.value = false;
    deferredPrompt.value = null;
}

function dismiss() {
    showPrompt.value = false;
    localStorage.setItem("ledger:pwa-dismissed", "1");
}
</script>

<template>
    <Transition name="fade">
        <div v-if="showPrompt" class="pwa-prompt" role="dialog" aria-label="Pasang aplikasi Ledger">
            <BrandMark />
            <div class="min-w-0 flex-1">
                <p class="text-sm font-semibold">Pasang Ledger di HP kamu</p>
                <p class="text-xs text-muted">Buka langsung dari layar utama, kayak aplikasi biasa.</p>
            </div>
            <button type="button" class="btn btn-primary btn-sm" @click="installPwa"><Download aria-hidden="true" />Pasang</button>
            <button type="button" class="icon-btn is-plain" aria-label="Nanti aja" @click="dismiss"><X aria-hidden="true" /></button>
        </div>
    </Transition>
</template>
