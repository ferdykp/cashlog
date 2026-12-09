<script setup>
import { useRoute } from "vue-router";
import { Moon, MoreHorizontal, Plus, Sun } from "@lucide/vue";
import BrandMark from "@/components/BrandMark.vue";
import { useAuthStore } from "@/stores/auth";
import { useTheme } from "@/composables/useTheme";
import { primaryNav, isActivePath } from "@/lib/navigation";

const emit = defineEmits(["more"]);
const route = useRoute();
const auth = useAuthStore();
const { isDark, toggleTheme } = useTheme();
</script>

<template>
    <aside class="rail" aria-label="Navigasi utama">
        <router-link to="/dashboard" class="rail-brand" aria-label="Ledger, ke beranda"><BrandMark /></router-link>
        <router-link to="/transactions/create" class="rail-add" aria-label="Catat transaksi" title="Catat transaksi (N)">
            <Plus aria-hidden="true" />
        </router-link>
        <nav class="rail-nav">
            <router-link
                v-for="item in primaryNav"
                :key="item.path"
                :to="item.path"
                class="rail-item"
                :class="{ 'is-active': isActivePath(route, item.path) }"
                :aria-current="isActivePath(route, item.path) ? 'page' : undefined"
            >
                <component :is="item.icon" aria-hidden="true" />
                <span>{{ item.name }}</span>
            </router-link>
            <button type="button" class="rail-item" @click="emit('more')">
                <MoreHorizontal aria-hidden="true" />
                <span>Lainnya</span>
            </button>
        </nav>
        <div class="rail-foot">
            <button
                type="button"
                class="rail-icon"
                :aria-label="isDark ? 'Pakai mode terang' : 'Pakai mode gelap'"
                :title="isDark ? 'Mode terang' : 'Mode gelap'"
                @click="toggleTheme"
            >
                <Sun v-if="isDark" aria-hidden="true" />
                <Moon v-else aria-hidden="true" />
            </button>
            <router-link to="/settings" class="rail-avatar" :aria-label="`Pengaturan akun ${auth.user?.name || ''}`">
                {{ (auth.user?.name || "L").charAt(0).toUpperCase() }}
            </router-link>
        </div>
    </aside>
</template>
