<script setup>
import { computed, onMounted, onUnmounted, provide, ref, watch } from "vue";
import { useRoute, useRouter } from "vue-router";
import NavRail from "@/components/shell/NavRail.vue";
import BottomNav from "@/components/shell/BottomNav.vue";
import MobileTopBar from "@/components/shell/MobileTopBar.vue";
import QuickAddSheet from "@/components/shell/QuickAddSheet.vue";
import MenuSheet from "@/components/shell/MenuSheet.vue";
import PlanHubTabs from "@/components/PlanHubTabs.vue";

const route = useRoute();
const router = useRouter();
const composer = ref(false);
const menu = ref(false);
provide("openMenu", () => (menu.value = true));
provide("openComposer", () => (composer.value = true));
// Full-screen flows (the composer) bring their own header and hide the nav.
const focusMode = computed(() => Boolean(route.meta.focus));
const ownHeader = computed(() => Boolean(route.meta.ownHeader) || focusMode.value);

watch(
    () => route.fullPath,
    () => {
        composer.value = false;
        menu.value = false;
    },
);
watch(
    () => route.meta.title,
    (title) => {
        document.title = title ? `${title} · Ledger` : "Ledger";
    },
    { immediate: true },
);

// "N" opens the composer from anywhere on desktop, like a quick-add key.
function onKey(event) {
    if (event.defaultPrevented || event.metaKey || event.ctrlKey || event.altKey) return;
    const tag = event.target?.tagName;
    if (["INPUT", "TEXTAREA", "SELECT"].includes(tag) || event.target?.isContentEditable) return;
    if (document.querySelector("[aria-modal='true']")) return;
    if (event.key === "n" || event.key === "N") {
        event.preventDefault();
        router.push("/transactions/create");
    }
}
onMounted(() => window.addEventListener("keydown", onKey));
onUnmounted(() => window.removeEventListener("keydown", onKey));
</script>

<template>
    <div class="shell" :class="{ 'is-focus': focusMode }">
        <a href="#main-content" class="skip-link">Langsung ke konten</a>
        <NavRail class="hidden lg:flex" @more="menu = true" />
        <div class="shell-main">
            <MobileTopBar v-if="!ownHeader" class="lg:hidden" @menu="menu = true" />
            <main id="main-content" class="shell-content" tabindex="-1">
                <PlanHubTabs />
                <router-view v-slot="{ Component, route: child }">
                    <transition name="content-page" mode="out-in" appear>
                        <component :is="Component" :key="child.path" />
                    </transition>
                </router-view>
            </main>
        </div>
        <BottomNav v-if="!focusMode" class="lg:hidden" :composer-open="composer" @compose="composer = true" />
        <QuickAddSheet :open="composer" @close="composer = false" />
        <MenuSheet :open="menu" @close="menu = false" />
    </div>
</template>
