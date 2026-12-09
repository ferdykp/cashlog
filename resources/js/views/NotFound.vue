<script setup>
import { useAuthStore } from "@/stores/auth";
import EmptyState from "@/components/ui/EmptyState.vue";

const authStore = useAuthStore();
</script>

<template>
    <main class="not-found">
        <p class="not-found-code money" aria-hidden="true">404</p>
        <EmptyState art="search" title="Halamannya gak ketemu" text="Alamat yang kamu buka gak ada, atau sudah dipindah.">
            <router-link :to="authStore.user ? '/dashboard' : '/login'" class="btn btn-primary">
                {{ authStore.user ? "Balik ke Beranda" : "Masuk" }}
            </router-link>
        </EmptyState>
    </main>
</template>
