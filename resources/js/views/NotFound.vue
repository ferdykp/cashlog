<script setup>
import { useAuthStore } from "@/stores/auth";

const authStore = useAuthStore();
</script>

<template>
    <main
        class="min-h-screen flex items-center justify-center p-6 bg-base-50 font-body"
    >
        <div class="max-w-md text-center space-y-4">
            <p class="font-mono-money text-5xl font-extrabold text-violet-600">
                404
            </p>
            <h1 class="font-display text-2xl font-bold text-ink-900">
                Halaman tidak ditemukan
            </h1>
            <p class="text-sm text-ink-600">
                Alamat yang Anda buka tidak tersedia atau sudah dipindahkan.
            </p>
            <router-link
                :to="authStore.user ? '/dashboard' : '/login'"
                class="inline-flex h-11 items-center justify-center rounded-xl bg-violet-600 px-5 text-sm font-bold text-white"
            >
                {{ authStore.user ? "Kembali ke Beranda" : "Masuk" }}
            </router-link>
        </div>
    </main>
</template>
