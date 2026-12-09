<script setup>
import { AlertTriangle, HelpCircle } from "@lucide/vue";
import { confirmState, settleConfirm } from "@/composables/useConfirm";
</script>
<template>
    <Teleport to="body">
        <div v-if="confirmState.open" v-dialog="() => settleConfirm(false)" class="dialog-backdrop" style="z-index: 70" @click.self="settleConfirm(false)">
            <div class="sheet-panel text-center" style="--dialog-w: 400px">
                <div
                    class="mx-auto mb-3 grid h-12 w-12 place-items-center rounded-full"
                    :class="confirmState.danger ? 'bg-neg-soft text-neg' : 'bg-accent-soft text-accent-ink'"
                >
                    <AlertTriangle v-if="confirmState.danger" class="h-6 w-6" aria-hidden="true" />
                    <HelpCircle v-else class="h-6 w-6" aria-hidden="true" />
                </div>
                <h2 class="sheet-title" style="font-size: 17px">{{ confirmState.message }}</h2>
                <div class="mt-5 grid grid-cols-2 gap-2">
                    <button type="button" class="btn btn-secondary" @click="settleConfirm(false)">Gak jadi</button>
                    <button type="button" class="btn" :class="confirmState.danger ? 'btn-danger' : 'btn-primary'" @click="settleConfirm(true)">
                        {{ confirmState.confirmLabel }}
                    </button>
                </div>
            </div>
        </div>
    </Teleport>
</template>
