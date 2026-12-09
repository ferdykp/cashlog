<script setup>
// "Geser buat simpan": drag the knob to the end to submit. Keyboard (Enter /
// Space) and a mouse click submit directly, so it never blocks anyone.
import { ref } from "vue";
import { ArrowRight, Check, LoaderCircle } from "@lucide/vue";
import { haptic } from "@/lib/ui";

const props = defineProps({
    label: { type: String, default: "Geser buat simpan" },
    hint: { type: String, default: "" },
    busy: { type: Boolean, default: false },
    disabled: { type: Boolean, default: false },
});
const emit = defineEmits(["confirm"]);
const root = ref(null);
const x = ref(0);
const dragging = ref(false);
const done = ref(false);
let start = 0;
let max = 0;
let pointerType = "mouse";
let moved = false;

function down(event) {
    if (props.disabled || props.busy) return;
    pointerType = event.pointerType;
    moved = false;
    if (event.pointerType === "mouse" && event.button !== 0) return;
    max = root.value.clientWidth - 60;
    start = event.clientX - x.value;
    dragging.value = true;
    root.value.setPointerCapture?.(event.pointerId);
}
function move(event) {
    if (!dragging.value) return;
    const next = Math.max(0, Math.min(max, event.clientX - start));
    if (Math.abs(next - x.value) > 2) moved = true;
    x.value = next;
}
function up() {
    if (!dragging.value) return;
    dragging.value = false;
    if (x.value >= max * 0.82) {
        x.value = max;
        fire();
        window.setTimeout(() => (x.value = 0), 450);
    } else {
        x.value = 0;
    }
}
function click(event) {
    // Touch needs the swipe; a mouse click or keyboard press confirms at once.
    if (event.detail === 0 || (pointerType === "mouse" && !moved)) fire();
}
function fire() {
    if (props.disabled || props.busy) return;
    haptic([10, 30, 16]);
    done.value = true;
    window.setTimeout(() => (done.value = false), 700);
    emit("confirm");
}
</script>

<template>
    <button
        ref="root"
        type="button"
        class="swipe"
        :class="{ 'is-dragging': dragging, 'is-done': done }"
        :style="{ '--swipe-x': `${x}px`, '--swipe-p': max ? x / max : 0 }"
        :disabled="disabled"
        :aria-label="busy ? 'Menyimpan…' : `${label}. Tekan Enter untuk menyimpan`"
        @pointerdown="down"
        @pointermove="move"
        @pointerup="up"
        @pointercancel="up"
        @click="click"
    >
        <span class="swipe-fill" aria-hidden="true" />
        <span class="swipe-knob" aria-hidden="true">
            <LoaderCircle v-if="busy" class="animate-spin" />
            <Check v-else-if="done" />
            <ArrowRight v-else />
        </span>
        <span class="swipe-label">{{ busy ? "Menyimpan…" : label }}</span>
        <span v-if="hint && !busy" class="swipe-hint hidden sm:inline">{{ hint }}</span>
    </button>
</template>
