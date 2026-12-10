<script setup>
import { ChevronRight, LogOut, Moon, Sun } from "@lucide/vue";
import Sheet from "@/components/ui/Sheet.vue";
import { useAuthStore } from "@/stores/auth";
import { useTheme } from "@/composables/useTheme";
import { moreNav, primaryNav } from "@/lib/navigation";

defineProps({ open: { type: Boolean, default: false } });
const emit = defineEmits(["close"]);
const auth = useAuthStore();
const { isDark, setTheme } = useTheme();
const mobileOnly = primaryNav.filter((item) => ["/patungan", "/report", "/kolaborasi", "/goals", "/aset", "/bills"].includes(item.path));
</script>

<template>
    <Sheet :open="open" title="Semua menu" :subtitle="auth.user?.email || ''" width="560px" @close="emit('close')">
        <div class="menu-grid">
            <router-link v-for="item in mobileOnly" :key="item.path" :to="item.path" class="menu-tile lg:hidden" @click="emit('close')">
                <span class="menu-tile-icon"><component :is="item.icon" aria-hidden="true" /></span>
                <b>{{ item.name }}</b>
            </router-link>
            <router-link v-for="item in moreNav" :key="item.path" :to="item.path" class="menu-tile" @click="emit('close')">
                <span class="menu-tile-icon"><component :is="item.icon" aria-hidden="true" /></span>
                <span class="min-w-0"><b>{{ item.name }}</b><small>{{ item.detail }}</small></span>
                <ChevronRight class="menu-tile-arrow" aria-hidden="true" />
            </router-link>
        </div>
        <div class="mt-4 flex items-center justify-between gap-3 rounded-[18px] border border-line bg-surface p-2 pl-4">
            <span class="text-sm text-muted">Tampilan</span>
            <div class="seg" role="group" aria-label="Pilih tema">
                <button type="button" class="seg-item" :aria-pressed="isDark" @click="setTheme('dark')"><Moon aria-hidden="true" />Gelap</button>
                <button type="button" class="seg-item" :aria-pressed="!isDark" @click="setTheme('light')"><Sun aria-hidden="true" />Terang</button>
            </div>
        </div>
        <button type="button" class="btn btn-ghost btn-block mt-2" @click="emit('close'); auth.logout()"><LogOut aria-hidden="true" />Keluar dari akun</button>
    </Sheet>
</template>
