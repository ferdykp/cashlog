<script setup>
defineProps({
    title: { type: String, required: true },
    subtitle: { type: String, default: "" },
    eyebrow: { type: String, default: "" },
});
</script>

<template>
    <header class="page-head">
        <div class="min-w-0">
            <span v-if="eyebrow" class="eyebrow">{{ eyebrow }}</span>
            <h1>{{ title }}</h1>
            <p v-if="subtitle || $slots.subtitle" class="page-sub"><slot name="subtitle">{{ subtitle }}</slot></p>
        </div>
        <div v-if="$slots.default" class="page-actions"><slot /></div>
    </header>
</template>
