<!-- resources/js/views/TransactionCreate.vue -->
<script setup>
import { computed } from "vue";
import { useRoute, useRouter } from "vue-router";
import TransactionComposer from "@/components/TransactionComposer.vue";

const route = useRoute();
const router = useRouter();
const editId = computed(() => route.params.id || null);
const initial = { ...route.query };

function back() {
    if (window.history.state?.back) router.back();
    else router.push(editId.value ? "/transactions" : "/dashboard");
}
function saved({ again }) {
    if (again) return;
    router.push(editId.value ? "/transactions" : "/dashboard");
}
</script>

<template>
    <div class="app-page is-narrow transaction-editor">
        <TransactionComposer variant="page" :edit-id="editId" :initial="initial" @back="back" @saved="saved" />
    </div>
</template>
