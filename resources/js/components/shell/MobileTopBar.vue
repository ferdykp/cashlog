<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from "vue";
import { useRoute } from "vue-router";
import { Menu } from "@lucide/vue";
import BrandMark from "@/components/BrandMark.vue";

const emit = defineEmits(["menu"]);
const route = useRoute();
const title = computed(() => route.meta.title || "Ledger");
// The page shows its own big title; the bar only repeats it once that has scrolled away.
const scrolled = ref(false);
function onScroll() {
    scrolled.value = window.scrollY > 64;
}
onMounted(() => {
    onScroll();
    window.addEventListener("scroll", onScroll, { passive: true });
});
onBeforeUnmount(() => window.removeEventListener("scroll", onScroll));
</script>

<template>
    <header class="topbar" :class="{ 'is-scrolled': scrolled }">
        <router-link to="/dashboard" class="topbar-brand" aria-label="Ledger, ke beranda"><BrandMark /></router-link>
        <span class="topbar-title" :aria-hidden="!scrolled">{{ title }}</span>
        <button type="button" class="icon-btn" aria-label="Buka semua menu" @click="emit('menu')"><Menu aria-hidden="true" /></button>
    </header>
</template>
