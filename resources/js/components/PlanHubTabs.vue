<script setup>
import { computed } from "vue";
import { useRoute } from "vue-router";
import { PiggyBank, ReceiptText, Target, TrendingUp } from "@lucide/vue";

// Di HP tab "Rencana" adalah hub: satu baris pintasan ke semua halaman perencanaan,
// supaya Tagihan dan Investasi tidak hanya bisa dibuka dari sidebar desktop.
const tabs = [
    { name: "Anggaran", path: "/budget", icon: PiggyBank },
    { name: "Target", path: "/goals", icon: Target },
    { name: "Investasi", path: "/investasi", icon: TrendingUp },
    { name: "Tagihan", path: "/bills", icon: ReceiptText },
];

const route = useRoute();
const isActive = (path) =>
    route.path === path || route.path.startsWith(`${path}/`);
const visible = computed(() => tabs.some((tab) => isActive(tab.path)));
</script>

<template>
    <nav v-if="visible" class="plan-hub-tabs lg:hidden" aria-label="Rencana">
        <router-link
            v-for="tab in tabs"
            :key="tab.path"
            :to="tab.path"
            class="plan-hub-tab"
            :class="{ 'is-active': isActive(tab.path) }"
            :aria-current="isActive(tab.path) ? 'page' : undefined"
        >
            <component :is="tab.icon" aria-hidden="true" />
            <span>{{ tab.name }}</span>
        </router-link>
    </nav>
</template>

<style scoped>
.plan-hub-tabs {
    display: flex;
    gap: 6px;
    margin-bottom: 16px;
    padding: 4px;
    overflow-x: auto;
    scrollbar-width: none;
    background: var(--color-base-100, #f1f3f2);
    border: 1px solid var(--color-line-200);
    border-radius: 14px;
}
.plan-hub-tabs::-webkit-scrollbar {
    display: none;
}
.plan-hub-tab {
    flex: 1 0 auto;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    min-height: 40px;
    padding: 0 12px;
    border-radius: 10px;
    font-size: 13px;
    font-weight: 650;
    white-space: nowrap;
    color: var(--color-ink-600);
}
.plan-hub-tab svg {
    width: 16px;
    height: 16px;
}
.plan-hub-tab.is-active {
    color: var(--color-primary-700);
    background: var(--color-paper-0);
    box-shadow: 0 1px 2px #10241d14;
}
.plan-hub-tab:focus-visible {
    outline: 2px solid var(--color-primary-600);
    outline-offset: 2px;
}
</style>
