<script setup>
import { AlertTriangle } from "@lucide/vue";
import { confirmState, settleConfirm } from "@/composables/useConfirm";
</script>
<template>
    <div
        v-if="confirmState.open"
        v-dialog="() => settleConfirm(false)"
        class="dialog-backdrop fixed inset-0 z-[60] bg-black/35 backdrop-blur-sm grid place-items-end sm:place-items-center p-0 sm:p-4"
        @click="settleConfirm(false)"
    >
        <div
            class="bg-paper-0 w-full sm:max-w-sm rounded-t-[28px] sm:rounded-[24px] p-6 shadow-soft space-y-4 text-center"
            @click.stop
        >
            <div
                class="w-12 h-12 rounded-full flex items-center justify-center mx-auto"
                :class="
                    confirmState.danger
                        ? 'bg-expense-100 text-expense-600'
                        : 'bg-primary-100 text-primary-700'
                "
            >
                <AlertTriangle class="w-6 h-6" />
            </div>
            <h3 class="font-display font-bold text-base text-ink-900">
                {{ confirmState.message }}
            </h3>
            <div class="grid grid-cols-2 gap-3">
                <button
                    type="button"
                    class="secondary-button justify-center"
                    @click="settleConfirm(false)"
                >
                    Batal
                </button>
                <button
                    type="button"
                    class="primary-button justify-center"
                    :class="confirmState.danger ? 'bg-expense-600 hover:bg-expense-700' : ''"
                    @click="settleConfirm(true)"
                >
                    {{ confirmState.confirmLabel }}
                </button>
            </div>
        </div>
    </div>
</template>
