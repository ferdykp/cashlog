<script setup>
// "Ketik seperti chat": one line, Enter sends. The parent decides what to do.
import { ref } from "vue";
import { ArrowUp, LoaderCircle, MessageCircle } from "@lucide/vue";

const props = defineProps({
    placeholder: { type: String, default: "Habis jajan apa? Ketik aja di sini" },
    busy: { type: Boolean, default: false },
    label: { type: String, default: "Catat dengan kalimat" },
    autofocus: { type: Boolean, default: false },
});
const model = defineModel({ type: String, default: "" });
const emit = defineEmits(["submit"]);
const input = ref(null);
defineExpose({ focus: () => input.value?.focus() });

function submit() {
    const text = model.value.trim();
    if (!text || props.busy) return;
    emit("submit", text);
}
</script>

<template>
    <form class="chat-input" role="search" @submit.prevent="submit">
        <MessageCircle class="spark" aria-hidden="true" />
        <input
            ref="input"
            v-model="model"
            type="text"
            enterkeyhint="send"
            autocomplete="off"
            :autofocus="autofocus"
            :aria-label="label"
            :placeholder="placeholder"
            maxlength="300"
        />
        <button
            type="submit"
            class="chat-send"
            :class="{ 'is-ready': model.trim() }"
            :aria-label="busy ? 'Sedang membaca' : 'Kirim'"
            :disabled="busy"
        >
            <LoaderCircle v-if="busy" class="animate-spin" aria-hidden="true" />
            <ArrowUp v-else aria-hidden="true" />
        </button>
    </form>
</template>
