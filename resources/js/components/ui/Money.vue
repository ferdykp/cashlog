<script setup>
// Money with tabular digits; `signed` adds +/−, `tone` colours by sign.
import { computed } from "vue";
import { formatRupiah, formatCompact } from "@/utils/formatters";

const props = defineProps({
    value: { type: [String, Number], default: 0 },
    signed: { type: String, default: "" }, // "income" | "expense" | "" (auto from value)
    tone: { type: Boolean, default: false },
    masked: { type: Boolean, default: false },
    compact: { type: Boolean, default: false },
});
const negative = computed(() => props.signed === "expense" || (!props.signed && String(props.value).trim().startsWith("-")));
const text = computed(() => {
    if (props.masked) return "Rp ••••••";
    const raw = String(props.value ?? "0").replace(/^-/, "");
    const body = props.compact ? formatCompact(raw) : formatRupiah(raw);
    if (props.signed === "income") return `+${body}`;
    if (negative.value && (props.signed || Number(raw) !== 0)) return `−${body}`;
    return body;
});
</script>

<template>
    <span
        class="money"
        :class="tone ? (negative ? 'money-neg' : signed === 'income' ? 'money-pos' : '') : ''"
        :aria-label="masked ? 'Nominal disembunyikan' : undefined"
        >{{ text }}</span
    >
</template>
