<script setup>
import { computed } from "vue";
import { useRoute } from "vue-router";
import { House, List, Plus, PieChart, Wallet } from "@lucide/vue";
import { isActivePath, planPaths } from "@/lib/navigation";

const props = defineProps({ composerOpen: { type: Boolean, default: false } });
const emit = defineEmits(["compose"]);
const route = useRoute();
const inPlan = computed(() => planPaths.some((path) => isActivePath(route, path)));
const items = computed(() => [
    { name: "Beranda", path: "/dashboard", icon: House, active: isActivePath(route, "/dashboard") },
    { name: "Aktivitas", path: "/transactions", icon: List, active: isActivePath(route, "/transactions") },
    { plus: true },
    { name: "Rencana", path: "/budget", icon: PieChart, active: inPlan.value },
    { name: "Dompet", path: "/accounts", icon: Wallet, active: isActivePath(route, "/accounts") },
]);
</script>

<template>
    <nav class="bottom-nav" aria-label="Navigasi utama">
        <template v-for="(item, index) in items" :key="index">
            <button
                v-if="item.plus"
                type="button"
                class="bottom-nav-add"
                aria-label="Catat"
                aria-controls="quick-action-sheet"
                :aria-expanded="props.composerOpen"
                @click="emit('compose')"
            >
                <Plus aria-hidden="true" />
            </button>
            <router-link
                v-else
                :to="item.path"
                class="bottom-nav-item"
                :class="{ 'is-active': item.active }"
                :aria-label="item.name"
                :aria-current="item.active ? 'page' : undefined"
            >
                <component :is="item.icon" aria-hidden="true" />
                <span class="sr-only">{{ item.name }}</span>
            </router-link>
        </template>
    </nav>
</template>
