<script setup>
import { computed } from "vue";
import { useRoute } from "vue-router";
import { Menu } from "@lucide/vue";
import BrandMark from "@/components/BrandMark.vue";

const emit = defineEmits(["menu"]);
const route = useRoute();
const title = computed(() => route.meta.title || "Ledger");
</script>

<template>
    <header class="topbar">
        <router-link to="/dashboard" class="topbar-brand" aria-label="Ledger, ke beranda"><BrandMark /></router-link>
        <span class="topbar-title">{{ title }}</span>
        <button type="button" class="icon-btn" aria-label="Buka semua menu" @click="emit('menu')"><Menu aria-hidden="true" /></button>
    </header>
</template>
