<script setup>
import { useNotificationStore } from "../stores/notification";
import { AlertTriangle, Check, Info, X } from "@lucide/vue";

const notificationStore = useNotificationStore();
</script>

<template>
    <div class="toast-container" aria-live="polite" aria-relevant="additions text" aria-atomic="false">
        <TransitionGroup name="toast" tag="div" class="flex flex-col gap-2 w-full">
            <div
                v-for="toast in notificationStore.notifications"
                :key="toast.id"
                class="toast"
                :class="`is-${toast.type || 'info'}`"
                :role="toast.type === 'error' ? 'alert' : 'status'"
            >
                <span class="toast-icon" aria-hidden="true">
                    <Check v-if="toast.type === 'success'" />
                    <X v-else-if="toast.type === 'error'" />
                    <AlertTriangle v-else-if="toast.type === 'warning'" />
                    <Info v-else />
                </span>
                <span class="toast-msg">{{ toast.message }}</span>
                <button type="button" class="toast-close" aria-label="Tutup notifikasi" @click="notificationStore.remove(toast.id)">
                    <X aria-hidden="true" />
                </button>
            </div>
        </TransitionGroup>
    </div>
</template>

<style scoped>
.toast-enter-from {
    opacity: 0;
    transform: translateY(14px) scale(0.97);
}
.toast-leave-to {
    opacity: 0;
    transform: translateY(-6px);
}
.toast-enter-active {
    transition:
        opacity 260ms var(--ease),
        transform 360ms var(--spring);
}
.toast-leave-active {
    transition:
        opacity 200ms var(--ease),
        transform 200ms var(--ease);
}
</style>
