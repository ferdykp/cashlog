<script setup>
import { computed } from "vue";
import { useRoute } from "vue-router";
import { isActivePath } from "@/lib/navigation";

// On phones "Rencana" is a hub: one segmented row for every planning page.
const tabs = [
    { name: "Anggaran", path: "/budget" },
    { name: "Target", path: "/goals" },
    { name: "Investasi", path: "/investasi" },
    { name: "Tagihan", path: "/bills" },
];
const route = useRoute();
const visible = computed(() => tabs.some((tab) => isActivePath(route, tab.path)));
</script>

<template>
    <nav v-if="visible" class="plan-hub lg:hidden" aria-label="Rencana">
        <p class="plan-hub-title">Rencana kamu</p>
        <div class="seg is-scroll">
            <router-link
                v-for="tab in tabs"
                :key="tab.path"
                :to="tab.path"
                class="seg-item"
                :aria-current="isActivePath(route, tab.path) ? 'page' : undefined"
                >{{ tab.name }}</router-link
            >
        </div>
    </nav>
</template>
