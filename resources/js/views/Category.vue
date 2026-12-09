<!-- resources/js/views/Category.vue -->
<script setup>
import { ref, onMounted, computed } from "vue";
import { storeToRefs } from "pinia";
import { useCategoryStore } from "@/stores/category";
import { useNotificationStore } from "@/stores/notification";
import PageHeader from "@/components/ui/PageHeader.vue";
import EmptyState from "@/components/ui/EmptyState.vue";
import Sheet from "@/components/ui/Sheet.vue";
import { categoryStyle, initials } from "@/lib/ui";
import {
    Tag,
    Plus,
    Pencil,
    Trash2,
    Utensils,
    Car,
    ShoppingBag,
    MoreHorizontal,
    Wallet,
    Building2,
    TrendingUp,
    TrendingDown,
    X,
    Check,
    AlertTriangle,
    Loader2,
} from "@lucide/vue";

const categoryStore = useCategoryStore();
const notifyStore = useNotificationStore();
const { categories, isLoading } = storeToRefs(categoryStore);

// Tab Active Filter
const activeTab = ref("expense"); // 'expense' | 'income'

// Modal States
const isCreateModalOpen = ref(false);
const isEditModalOpen = ref(false);
const isDeleteModalOpen = ref(false);

const isSubmitting = ref(false);
const selectedCategory = ref(null);

// Form State
const form = ref({
    name: "",
    type: "expense",
    color: "#6C4CF1",
    icon: "utensils",
});

const colorSwatches = [
    "#6C4CF1",
    "#17B978",
    "#FFB020",
    "#00AED6",
    "#F0473E",
    "#EC4899",
];

// Map Ikon Lucide untuk Render Dinamis
const iconMap = {
    utensils: Utensils,
    car: Car,
    "shopping-bag": ShoppingBag,
    "more-horizontal": MoreHorizontal,
    wallet: Wallet,
    building: Building2,
};

function getIconComponent(iconName) {
    return iconMap[iconName] || Tag;
}

const filteredCategories = computed(() => {
    return categories.value.filter((cat) => cat.type === activeTab.value);
});

onMounted(async () => {
    await categoryStore.fetchCategories();
});

function closeForm() {
    isCreateModalOpen.value = false;
    isEditModalOpen.value = false;
}

function openCreateModal() {
    form.value = {
        name: "",
        type: activeTab.value,
        color: "#6C4CF1",
        icon: "utensils",
    };
    isCreateModalOpen.value = true;
}

function openEditModal(cat) {
    selectedCategory.value = cat;
    form.value = { ...cat };
    isEditModalOpen.value = true;
}

const categoryInUse = (cat) =>
    Boolean(
        cat &&
            (cat.transactions_count ||
                cat.budgets_count ||
                cat.children?.length),
    );
const typeLocked = computed(
    () => isEditModalOpen.value && categoryInUse(selectedCategory.value),
);

function confirmDelete(cat) {
    selectedCategory.value = cat;
    isDeleteModalOpen.value = true;
}

async function handleCreate() {
    if (isSubmitting.value) return;
    if (!form.value.name.trim()) return;
    isSubmitting.value = true;
    try {
        await categoryStore.addCategory(form.value);
        notifyStore.notify({
            message: "Kategori berhasil ditambahkan!",
            type: "success",
        });
        isCreateModalOpen.value = false;
    } catch (err) {
        notifyStore.notify({
            message: err.response?.data?.message || "Gagal membuat kategori.",
            type: "error",
        });
    } finally {
        isSubmitting.value = false;
    }
}

async function handleUpdate() {
    if (isSubmitting.value) return;
    if (!form.value.name.trim() || !selectedCategory.value) return;
    isSubmitting.value = true;
    try {
        await categoryStore.updateCategory(
            selectedCategory.value.id,
            form.value,
        );
        notifyStore.notify({
            message: "Kategori berhasil diperbarui!",
            type: "success",
        });
        isEditModalOpen.value = false;
    } catch (err) {
        notifyStore.notify({
            message:
                err.response?.data?.message || "Gagal memperbarui kategori.",
            type: "error",
        });
    } finally {
        isSubmitting.value = false;
    }
}

async function handleDelete() {
    if (isSubmitting.value) return;
    if (!selectedCategory.value) return;
    isSubmitting.value = true;
    try {
        await categoryStore.deleteCategory(selectedCategory.value.id);
        notifyStore.notify({
            message: "Kategori berhasil dihapus.",
            type: "success",
        });
        isDeleteModalOpen.value = false;
    } catch (err) {
        notifyStore.notify({
            message: err.response?.data?.message || "Gagal menghapus kategori.",
            type: "error",
        });
    } finally {
        isSubmitting.value = false;
        selectedCategory.value = null;
    }
}
</script>

<template>
    <div class="app-page categories-page">
        <PageHeader title="Kategori" subtitle="Kelompokkan uang masuk dan keluar biar laporannya gampang dibaca.">
            <button type="button" class="btn btn-primary" @click="openCreateModal"><Plus aria-hidden="true" />Tambah kategori</button>
        </PageHeader>

        <div class="seg categories-tabs" role="tablist" aria-label="Jenis kategori">
            <button type="button" role="tab" class="seg-item" :aria-selected="activeTab === 'expense'" @click="activeTab = 'expense'"><TrendingDown aria-hidden="true" />Pengeluaran</button>
            <button type="button" role="tab" class="seg-item" :aria-selected="activeTab === 'income'" @click="activeTab = 'income'"><TrendingUp aria-hidden="true" />Pemasukan</button>
        </div>

        <div v-if="isLoading" class="categories-grid">
            <div v-for="i in 6" :key="i" class="card card-tight"><div class="skeleton-row"><i class="skeleton-block skeleton-dot" /><span class="skeleton-copy"><i class="skeleton-block skeleton-line" style="width: 60%" /></span></div></div>
        </div>

        <div v-else-if="filteredCategories.length === 0" class="card card-lg">
            <EmptyState art="list" :title="`Belum ada kategori ${activeTab === 'expense' ? 'pengeluaran' : 'pemasukan'}`" text="Bikin satu dulu, misalnya Makan, Transport, atau Gaji.">
                <button type="button" class="btn btn-primary btn-sm" @click="openCreateModal"><Plus aria-hidden="true" />Tambah kategori</button>
            </EmptyState>
        </div>

        <ul v-else class="categories-grid stagger">
            <li v-for="cat in filteredCategories" :key="cat.id" class="card card-tight category-item cat-tone" :style="categoryStyle(cat.color)">
                <span class="cat-badge">{{ initials(cat.name) }}</span>
                <span class="min-w-0 flex-1">
                    <b class="category-name">{{ cat.name }}</b>
                    <span v-if="cat.transactions_count" class="block text-xs text-muted">{{ cat.transactions_count }} transaksi</span>
                </span>
                <button type="button" class="icon-btn is-sm" :aria-label="`Edit kategori ${cat.name}`" @click="openEditModal(cat)"><Pencil aria-hidden="true" /></button>
                <button type="button" class="icon-btn is-sm is-danger" :aria-label="`Hapus kategori ${cat.name}`" @click="confirmDelete(cat)"><Trash2 aria-hidden="true" /></button>
            </li>
        </ul>

        <Sheet :open="isCreateModalOpen || isEditModalOpen" :title="isEditModalOpen ? 'Ubah kategori' : 'Kategori baru'" @close="closeForm">
            <form id="category-form" class="flex flex-col gap-4" @submit.prevent="isEditModalOpen ? handleUpdate() : handleCreate()">
                <label class="field"><span>Nama</span><input v-model="form.name" type="text" required placeholder="Makan & minum" /></label>
                <div class="field">
                    <span>Jenis</span>
                    <div class="seg" role="group" aria-label="Tipe kategori">
                        <button type="button" class="seg-item" :disabled="typeLocked" :aria-pressed="form.type === 'expense'" @click="form.type = 'expense'">Pengeluaran</button>
                        <button type="button" class="seg-item" :disabled="typeLocked" :aria-pressed="form.type === 'income'" @click="form.type = 'income'">Pemasukan</button>
                    </div>
                    <span v-if="typeLocked" class="field-hint">Jenisnya terkunci karena kategori ini sudah dipakai.</span>
                </div>
                <div class="field">
                    <span>Warna</span>
                    <div class="flex flex-wrap gap-2">
                        <button v-for="color in colorSwatches" :key="color" type="button" class="swatch" :style="{ background: color }" :aria-label="`Warna ${color}`" :aria-pressed="form.color === color" @click="form.color = color">
                            <Check v-if="form.color === color" aria-hidden="true" />
                        </button>
                    </div>
                </div>
                <div class="category-preview cat-tone" :style="categoryStyle(form.color)">
                    <span class="chip is-active"><i class="chip-dot" aria-hidden="true" />{{ form.name || "Contoh kategori" }}</span>
                </div>
            </form>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="closeForm">Batal</button>
                <button type="submit" form="category-form" class="btn btn-primary" :disabled="isSubmitting"><Loader2 v-if="isSubmitting" class="animate-spin" aria-hidden="true" />Simpan</button>
            </template>
        </Sheet>

        <Sheet :open="isDeleteModalOpen" title="Hapus kategori ini?" @close="isDeleteModalOpen = false">
            <p class="text-sm text-muted"><b class="text-ink">{{ selectedCategory?.name }}</b> bakal dihapus dari daftar.</p>
            <p v-if="selectedCategory?.transactions_count || selectedCategory?.budgets_count || selectedCategory?.children?.length" class="notice notice-warn mt-3">
                <AlertTriangle aria-hidden="true" />
                <span>
                    <template v-if="selectedCategory?.transactions_count">{{ selectedCategory.transactions_count }} transaksi jadi tanpa kategori. </template>
                    <template v-if="selectedCategory?.budgets_count">{{ selectedCategory.budgets_count }} jatah belanjanya ikut terhapus. </template>
                    <template v-if="selectedCategory?.children?.length">Subkategorinya jadi kategori utama.</template>
                </span>
            </p>
            <template #footer>
                <button type="button" class="btn btn-secondary" @click="isDeleteModalOpen = false">Gak jadi</button>
                <button type="button" class="btn btn-danger" :disabled="isSubmitting" @click="handleDelete"><Loader2 v-if="isSubmitting" class="animate-spin" aria-hidden="true" />{{ isSubmitting ? "Menghapus…" : "Ya, hapus" }}</button>
            </template>
        </Sheet>
    </div>
</template>

<style scoped>
.categories-tabs { max-width: 360px; }
.categories-tabs .seg-item { display: inline-flex; align-items: center; justify-content: center; gap: 6px; }
.categories-grid { display: grid; gap: 10px; margin: 0; padding: 0; list-style: none; }
@media (min-width: 640px) { .categories-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (min-width: 1024px) { .categories-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
.category-item { display: flex; align-items: center; gap: 12px; }
.category-name { display: block; font-size: 14px; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.category-preview { padding: 14px; border-radius: 16px; background: var(--surface-2); }
</style>
