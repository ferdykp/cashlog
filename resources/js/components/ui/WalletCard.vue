<script setup>
import { computed } from "vue";
import AnimatedMoney from "@/components/AnimatedMoney.vue";

const props = defineProps({
    type: { type: String, default: "bank" },
    name: { type: String, required: true },
    value: { type: [String, Number], default: 0 },
    note: { type: String, default: "" },
    position: { type: String, default: "" },
    masked: { type: Boolean, default: false },
    walletStyle: { type: Object, default: () => ({}) },
    typeLabel: { type: String, default: "" },
});
const style = computed(() => props.walletStyle);
</script>

<template>
    <article class="wallet-card" :style="style">
        <div class="wallet-card-top">
            <span>{{ typeLabel }}</span><span v-if="position">{{ position }}</span>
        </div>
        <div class="flex flex-col gap-0.5">
            <span class="wallet-card-name truncate">{{ name }}</span>
            <b class="wallet-card-value"><AnimatedMoney :value="value" :masked="masked" /></b>
            <span v-if="note" class="wallet-card-note truncate">{{ note }}</span>
        </div>
    </article>
</template>
