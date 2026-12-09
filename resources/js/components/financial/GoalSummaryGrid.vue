<script setup>
import AnimatedMoney from "@/components/AnimatedMoney.vue";

defineProps({
    totalBudget: { type: [String, Number], default: "0.00" },
    totalFunding: { type: [String, Number], default: "0.00" },
    activeCount: { type: Number, default: 0 },
});
</script>
<template>
    <section class="goal-summary-grid">
        <article
            class="surface-card goal-summary-card goal-summary-primary"
        >
            <p class="text-xs text-ink-500">Total anggaran target</p>
            <p class="mt-2 text-xl font-bold">
                <AnimatedMoney :value="totalBudget" />
            </p>
        </article>
        <article class="surface-card goal-summary-card">
            <p class="text-xs text-ink-500">Pendanaan target</p>
            <p class="mt-2 text-xl font-bold">
                <AnimatedMoney :value="totalFunding" />
            </p>
            <p class="mt-1 text-xs text-ink-500">
                Pembayaran target dan kas/aset yang sudah dialokasikan.
                Uangnya tetap di rekening atau aset asalnya; alokasi hanya
                menandai bagian yang disisihkan untuk target.
            </p>
        </article>
        <article class="surface-card goal-summary-card">
            <p class="text-xs text-ink-500">Target aktif</p>
            <p class="mt-2 text-xl font-bold">{{ activeCount }}</p>
        </article>
    </section>
</template>
