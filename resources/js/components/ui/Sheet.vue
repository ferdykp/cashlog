<script setup>
// Bottom sheet on phones, centred dialog from 640px. Focus trap, Escape and
// scroll lock come from the v-dialog directive.
import { X } from "@lucide/vue";

const props = defineProps({
    open: { type: Boolean, default: false },
    title: { type: String, default: "" },
    subtitle: { type: String, default: "" },
    width: { type: String, default: "520px" },
    closeLabel: { type: String, default: "Tutup" },
});
const emit = defineEmits(["close"]);
const titleId = `sheet-${Math.random().toString(36).slice(2, 8)}`;
</script>

<template>
    <Teleport to="body">
        <div
            v-if="props.open"
            v-dialog="() => emit('close')"
            class="dialog-backdrop"
            :aria-labelledby="props.title ? titleId : undefined"
            @click.self="emit('close')"
        >
            <section class="sheet-panel" :style="{ '--dialog-w': props.width }">
                <header v-if="props.title || $slots.header" class="sheet-head">
                    <slot name="header">
                        <div class="min-w-0">
                            <h2 :id="titleId" class="sheet-title">{{ props.title }}</h2>
                            <p v-if="props.subtitle" class="sheet-sub">{{ props.subtitle }}</p>
                        </div>
                    </slot>
                    <button type="button" class="icon-btn" :aria-label="props.closeLabel" @click="emit('close')">
                        <X aria-hidden="true" />
                    </button>
                </header>
                <slot />
                <footer v-if="$slots.footer" class="sheet-foot"><slot name="footer" /></footer>
            </section>
        </div>
    </Teleport>
</template>
