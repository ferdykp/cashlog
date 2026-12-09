<!-- src/views/Settings.vue -->

<script setup>
import { ref, onMounted, watch } from "vue";
import { storeToRefs } from "pinia";
import { useRouter, useRoute } from "vue-router";

import { useAuthStore } from "@/stores/auth";
import { useCategoryStore } from "@/stores/category";
import { useNotificationStore } from "@/stores/notification";

import {
    Pencil,
    Moon,
    Sun,
    ShieldCheck,
    FileSpreadsheet,
    FileText,
    Plus,
    Utensils,
    Car,
    Briefcase,
    ShoppingBag,
    Home,
    Loader2,
    ChevronDown,
    ChevronRight,
    MessageCircle,
    User as UserIcon,
    LogOut,
    KeyRound,
    Eye,
    EyeOff,
    Mail,
} from "@lucide/vue";

import api from "@/lib/axios";
import { useTransactionExport } from "@/composables/useTransactionExport";
import { useTheme } from "@/composables/useTheme";

const router = useRouter();
const route = useRoute();

const authStore = useAuthStore();
const categoryStore = useCategoryStore();
const notifyStore = useNotificationStore();

const { user } = storeToRefs(authStore);
const { exporting, handleExport } = useTransactionExport(user, notifyStore);
const { categories } = storeToRefs(categoryStore);
const { setTheme } = useTheme();

/*
|--------------------------------------------------------------------------
| Avatar
|--------------------------------------------------------------------------
*/

const fileInput = ref(null);
const avatarPreview = ref(null);
const selectedAvatarFile = ref(null);

/*
|--------------------------------------------------------------------------
| Profile
|--------------------------------------------------------------------------
*/

const profileForm = ref({
    name: user.value?.name || "",
    email: user.value?.email || "",
});

watch(
    user,
    (newUser) => {
        if (!newUser) return;

        profileForm.value.name = newUser.name || "";
        profileForm.value.email = newUser.email || "";

        if (newUser.avatar_url) {
            avatarPreview.value = newUser.avatar_url;
        }
    },
    {
        immediate: true,
    },
);

/*
|--------------------------------------------------------------------------
| Preferences
|--------------------------------------------------------------------------
*/

const currency = ref("IDR");
const language = ref("id");
const theme = ref(localStorage.getItem("theme") || "dark");

/*
|--------------------------------------------------------------------------
| Security
|--------------------------------------------------------------------------
*/

const isSavingProfile = ref(false);
const isLoggingOut = ref(false);
const isChangingPassword = ref(false);

const showCurrentPassword = ref(false);
const showNewPassword = ref(false);

const passwordForm = ref({
    current_password: "",
    password: "",
    password_confirmation: "",
});

/*
|--------------------------------------------------------------------------
| Password
|--------------------------------------------------------------------------
*/

async function handleChangePassword() {
    if (
        passwordForm.value.password !== passwordForm.value.password_confirmation
    ) {
        notifyStore.notify({
            message: "Konfirmasi password baru tidak sama.",
            type: "error",
        });

        return;
    }

    isChangingPassword.value = true;

    try {
        await api.put("/api/user/password", passwordForm.value);

        passwordForm.value = {
            current_password: "",
            password: "",
            password_confirmation: "",
        };

        notifyStore.notify({
            message:
                "Password berhasil diubah. Perangkat lain telah dikeluarkan.",
            type: "success",
        });
    } catch (err) {
        const errors = err.response?.data?.errors;

        notifyStore.notify({
            message:
                errors?.current_password?.[0] ||
                errors?.password?.[0] ||
                err.response?.data?.message ||
                "Gagal mengubah password.",
            type: "error",
        });
    } finally {
        isChangingPassword.value = false;
    }
}

/*
|--------------------------------------------------------------------------
| Category Icons
|--------------------------------------------------------------------------
*/

const iconMap = {
    makanan: Utensils,
    transportasi: Car,
    gaji: Briefcase,
    belanja: ShoppingBag,
    tagihan: Home,
};

function getCategoryIcon(name) {
    if (!name) return Utensils;

    const key = name.toLowerCase();

    for (const k in iconMap) {
        if (key.includes(k)) {
            return iconMap[k];
        }
    }

    return Utensils;
}

/*
|--------------------------------------------------------------------------
| Theme
|--------------------------------------------------------------------------
*/

function applyTheme(newTheme, persist = true) {
    theme.value = newTheme;

    setTheme(newTheme);

    if (persist) {
        void savePreferences();
    }

}

async function savePreferences() {
    try {
        await authStore.updateProfile({
            currency: currency.value,
            theme: theme.value,
        });
    } catch {
        notifyStore.notify({
            message: "Preferensi belum tersimpan di server.",
            type: "error",
        });
    }
}

/*
|--------------------------------------------------------------------------
| Mounted
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| Verifikasi email
|--------------------------------------------------------------------------
*/

const isResendingVerification = ref(false);

async function resendVerificationEmail() {
    if (isResendingVerification.value) return;
    isResendingVerification.value = true;
    try {
        const { data } = await api.post("/api/email/verification-notification");
        notifyStore.notify({
            message: data.message || "Tautan verifikasi dikirim.",
            type: "success",
        });
    } catch (err) {
        notifyStore.notify({
            message:
                err.response?.status === 429
                    ? "Terlalu sering. Tunggu sebentar lalu coba lagi."
                    : err.response?.data?.message ||
                      "Email verifikasi belum dapat dikirim.",
            type: "error",
        });
    } finally {
        isResendingVerification.value = false;
    }
}

onMounted(() => {
    if (route.query.email_verified === "1") {
        notifyStore.notify({
            message: "Email berhasil diverifikasi.",
            type: "success",
        });
    }
    if (categories.value.length === 0) {
        categoryStore.fetchCategories();
    }

    applyTheme(theme.value, false);
});

/*
|--------------------------------------------------------------------------
| Avatar
|--------------------------------------------------------------------------
*/

function triggerAvatarSelect() {
    fileInput.value?.click();
}

function handleAvatarChange(event) {
    const file = event.target.files[0];

    if (!file) return;

    if (file.size > 2 * 1024 * 1024) {
        notifyStore.notify({
            message: "Ukuran gambar maksimal 2MB.",
            type: "error",
        });

        return;
    }

    selectedAvatarFile.value = file;

    avatarPreview.value = URL.createObjectURL(file);
}

/*
|--------------------------------------------------------------------------
| Save Profile
|--------------------------------------------------------------------------
*/

async function handleSaveProfile() {
    isSavingProfile.value = true;

    try {
        const formData = new FormData();

        formData.append("name", profileForm.value.name);
        formData.append("email", profileForm.value.email);
        formData.append("currency", currency.value);
        formData.append("theme", theme.value);

        if (selectedAvatarFile.value) {
            formData.append("avatar", selectedAvatarFile.value);
        }

        await authStore.updateProfile(formData);

        notifyStore.notify({
            message: "Profil dan avatar berhasil diperbarui!",
            type: "success",
        });
    } catch (err) {
        notifyStore.notify({
            message: err.response?.data?.message || "Gagal memperbarui profil.",
            type: "error",
        });
    } finally {
        isSavingProfile.value = false;
    }
}

/*
|--------------------------------------------------------------------------
| Export
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| Logout
|--------------------------------------------------------------------------
*/

/*
|--------------------------------------------------------------------------
| Hapus akun
|--------------------------------------------------------------------------
*/

const isDeleteAccountOpen = ref(false);
const isDeletingAccount = ref(false);
const deleteAccountForm = ref({ confirm_email: "", password: "" });
const deleteAccountErrors = ref({});

function openDeleteAccount() {
    deleteAccountForm.value = { confirm_email: "", password: "" };
    deleteAccountErrors.value = {};
    isDeleteAccountOpen.value = true;
}

async function handleDeleteAccount() {
    if (isDeletingAccount.value) return;
    isDeletingAccount.value = true;
    deleteAccountErrors.value = {};
    try {
        await api.delete("/api/user", { data: deleteAccountForm.value });
        isDeleteAccountOpen.value = false;
        authStore.logoutLocal();
        notifyStore.notify({
            message: "Akun dan seluruh data Anda telah dihapus.",
            type: "success",
        });
        await router.replace("/login");
    } catch (err) {
        if (err.response?.status === 422) {
            deleteAccountErrors.value = err.response.data.errors || {};
        } else {
            notifyStore.notify({
                message:
                    err.response?.data?.message || "Akun belum dapat dihapus.",
                type: "error",
            });
        }
    } finally {
        isDeletingAccount.value = false;
    }
}

async function handleLogout() {
    isLoggingOut.value = true;

    try {
        await authStore.logout();

        router.push("/login");
    } catch (err) {
        notifyStore.notify({
            message: err.response?.data?.message || "Gagal melakukan logout.",
            type: "error",
        });
    } finally {
        isLoggingOut.value = false;
    }
}
</script>

<template>
    <div class="app-page page-shell space-y-6 font-body">
        <!-- =========================================================
         HEADER
    ========================================================== -->

        <div>
            <h1
                class="font-display text-2xl md:text-3xl font-bold text-ink-900"
            >
                Pengaturan
            </h1>

            <p class="text-ink-600 text-sm mt-1">
                Kelola profil, keamanan, dan preferensi akun Anda.
            </p>
        </div>

        <nav class="settings-shortcuts" aria-label="Bagian pengaturan">
            <a href="#profile">Profil</a
            ><a href="#security">Keamanan &amp; data</a
            ><a href="#preferences">Preferensi</a>
        </nav>

        <section
            v-if="user && !user.email_verified_at"
            id="email-verification"
            class="rounded-2xl border border-amber-200 bg-amber-50 p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4"
            aria-labelledby="email-verification-heading"
        >
            <div>
                <h2 id="email-verification-heading" class="font-semibold text-ink-900">Verifikasi email Anda</h2>
                <p class="text-sm text-ink-600 mt-1">Kami mengirim tautan verifikasi ke {{ user.email }}. Undangan Keuangan Bersama baru bisa diterima setelah email terverifikasi.</p>
                <p v-if="route.query.email_verified === 'invalid'" role="alert" class="text-xs text-expense-600 mt-2">Tautan verifikasi tidak valid atau sudah tidak cocok dengan email akun. Kirim ulang tautan baru.</p>
            </div>
            <button
                type="button"
                :disabled="isResendingVerification"
                class="shrink-0 min-h-11 px-4 rounded-lg bg-ink-900 text-white text-sm font-semibold flex items-center justify-center gap-2 hover:bg-ink-700 disabled:opacity-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600"
                @click="resendVerificationEmail"
            >
                <Loader2 v-if="isResendingVerification" class="w-4 h-4 animate-spin" />
                <Mail v-else class="w-4 h-4" />
                Kirim ulang tautan
            </button>
        </section>

        <section
            v-if="!user?.google_linked"
            class="rounded-2xl border border-amber-200 bg-amber-50 p-5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4"
            aria-labelledby="google-link-heading"
        >
            <div>
                <h2 id="google-link-heading" class="font-semibold text-ink-900">Hubungkan akun Google</h2>
                <p class="text-sm text-ink-600 mt-1">Login berikutnya akan lebih mudah. Pastikan email Google sama dengan email akun Anda ({{ user?.email }}).</p>
                <p v-if="route.query.google === 'email-mismatch'" role="alert" class="text-xs text-expense-600 mt-2">Email Google berbeda. Gunakan akun Google dengan email yang sama persis.</p>
                <p v-else-if="route.query.google === 'already-linked'" role="alert" class="text-xs text-expense-600 mt-2">Akun Google ini sudah terhubung dengan akun lain.</p>
                <p v-else-if="route.query.google === 'email-failed'" role="alert" class="text-xs text-expense-600 mt-2">Kode OTP belum dapat dikirim. Periksa pengaturan email lalu coba lagi.</p>
                <p v-else-if="route.query.google === 'failed'" role="alert" class="text-xs text-expense-600 mt-2">Google gagal memverifikasi akun. Silakan coba lagi.</p>
                <p v-else-if="route.query.google === 'not-configured'" role="alert" class="text-xs text-expense-600 mt-2">Login Google belum tersedia karena konfigurasi OAuth belum lengkap.</p>
                <p v-else-if="route.query.google === 'cancelled'" role="status" class="text-xs text-ink-600 mt-2">Proses pengaitan Google dibatalkan.</p>
            </div>
            <a href="/auth/google/redirect?intent=link" class="shrink-0 min-h-11 px-4 rounded-lg bg-ink-900 text-white text-sm font-semibold flex items-center justify-center hover:bg-ink-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600">Hubungkan Google</a>
        </section>

        <section v-else class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 flex items-center gap-3" aria-label="Status akun Google">
            <ShieldCheck class="w-5 h-5 text-emerald-700 shrink-0" />
            <div>
                <h2 class="font-semibold text-ink-900">Akun Google terhubung</h2>
                <p class="text-sm text-ink-600">{{ user?.email }} dapat digunakan untuk login.</p>
            </div>
        </section>
        <!-- =========================================================
         MAIN GRID
    ========================================================== -->

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <!-- =======================================================
           LEFT COLUMN
      ======================================================== -->

            <div class="lg:col-span-5 space-y-6">
                <!-- ================= PROFILE ================= -->

                <div
                    id="profile"
                    class="settings-section bg-paper-0 border border-line-200 rounded-3xl p-6 shadow-soft space-y-6"
                >
                    <h2 class="font-display font-bold text-base text-ink-900">
                        Profil
                    </h2>

                    <!-- Avatar -->

                    <div class="flex justify-center">
                        <div class="relative group">
                            <img
                                v-if="avatarPreview || user?.avatar_url"
                                :src="avatarPreview || user?.avatar_url"
                                alt="Avatar"
                                class="w-24 h-24 rounded-full object-cover border-4 border-violet-100 shadow-soft"
                            />

                            <div
                                v-else
                                class="w-24 h-24 rounded-full bg-violet-100 border-4 border-violet-50 flex items-center justify-center text-violet-500 shadow-soft"
                            >
                                <UserIcon class="w-12 h-12 stroke-[1.8]" />
                            </div>

                            <input
                                ref="fileInput"
                                type="file"
                                accept="image/*"
                                aria-label="Pilih foto avatar"
                                class="hidden"
                                @change="handleAvatarChange"
                            />

                            <button
                                type="button"
                                @click="triggerAvatarSelect"
                                class="absolute bottom-0 right-0 w-8 h-8 rounded-full bg-violet-600 text-white flex items-center justify-center shadow-soft hover:bg-violet-700 transition-all cursor-pointer btn-bounce"
                                title="Ubah Foto Avatar"
                            >
                                <Pencil class="w-4 h-4" />
                            </button>
                        </div>
                    </div>

                    <!-- Profile Form -->

                    <form @submit.prevent="handleSaveProfile" class="space-y-4">
                        <div class="space-y-1.5">
                            <label
                                class="block text-[11px] font-bold text-ink-300 uppercase tracking-wider"
                            >
                                NAMA LENGKAP
                            </label>

                            <input
                                v-model="profileForm.name"
                                type="text"
                                required
                                placeholder="Nama Anda"
                                class="w-full px-4 h-11 border border-line-200 rounded-xl bg-paper-0 focus:border-violet-600 focus:outline-none text-xs font-semibold text-ink-900 transition-colors"
                            />
                        </div>

                        <div class="space-y-1.5">
                            <label
                                class="block text-[11px] font-bold text-ink-300 uppercase tracking-wider"
                            >
                                EMAIL
                            </label>

                            <input
                                v-model="profileForm.email"
                                type="email"
                                required
                                :disabled="user?.google_linked"
                                placeholder="email@example.com"
                                class="w-full px-4 h-11 border border-line-200 rounded-xl bg-paper-0 focus:border-violet-600 focus:outline-none text-xs font-semibold text-ink-900 transition-colors"
                            />
                            <p v-if="user?.google_linked" class="text-xs text-ink-600">Email tidak dapat diubah selama akun Google terhubung agar keduanya tetap sama.</p>
                            <p v-else class="text-xs text-ink-600">Mengganti email akan meminta verifikasi ulang ke alamat baru.</p>
                        </div>

                        <button
                            type="submit"
                            :disabled="isSavingProfile"
                            class="w-full h-11 bg-violet-600 text-white font-bold text-xs rounded-xl shadow-violet btn-bounce cursor-pointer flex items-center justify-center gap-2 disabled:opacity-50"
                        >
                            <Loader2
                                v-if="isSavingProfile"
                                class="w-4 h-4 animate-spin"
                            />

                            <span>Simpan Profil</span>
                        </button>
                    </form>
                </div>

                <!-- ================= SECURITY ================= -->

                <div
                    id="security"
                    class="settings-section bg-paper-0 border border-line-200 rounded-3xl p-6 shadow-soft space-y-5"
                >
                    <div class="flex items-center justify-between">
                        <h2
                            class="font-display font-bold text-base text-ink-900"
                        >
                            Data & Keamanan
                        </h2>

                        <ShieldCheck class="w-5 h-5 text-ink-400" />
                    </div>

                    <!-- Change Password -->

                    <form
                        @submit.prevent="handleChangePassword"
                        class="space-y-3 pb-4 border-b border-line-200"
                    >
                        <div class="flex items-center gap-2">
                            <KeyRound class="w-4 h-4 text-violet-600" />

                            <p
                                class="font-display font-bold text-xs text-ink-900"
                            >
                                Ganti Password
                            </p>
                        </div>

                        <div class="relative">
                            <input
                                v-model="passwordForm.current_password"
                                :type="
                                    showCurrentPassword ? 'text' : 'password'
                                "
                                required
                                autocomplete="current-password"
                                placeholder="Password saat ini"
                                class="w-full h-11 px-4 pr-10 border border-line-200 rounded-xl text-xs focus:border-violet-600 focus:outline-none"
                            />

                            <button
                                type="button"
                                @click="
                                    showCurrentPassword = !showCurrentPassword
                                "
                                class="absolute right-3 top-3 text-ink-400"
                            >
                                <EyeOff
                                    v-if="showCurrentPassword"
                                    class="w-4 h-4"
                                />

                                <Eye v-else class="w-4 h-4" />
                            </button>
                        </div>

                        <div class="relative">
                            <input
                                v-model="passwordForm.password"
                                :type="showNewPassword ? 'text' : 'password'"
                                required
                                minlength="8"
                                autocomplete="new-password"
                                placeholder="Password baru (min. 8 karakter, huruf & angka)"
                                class="w-full h-11 px-4 pr-10 border border-line-200 rounded-xl text-xs focus:border-violet-600 focus:outline-none"
                            />

                            <button
                                type="button"
                                @click="showNewPassword = !showNewPassword"
                                class="absolute right-3 top-3 text-ink-400"
                            >
                                <EyeOff
                                    v-if="showNewPassword"
                                    class="w-4 h-4"
                                />

                                <Eye v-else class="w-4 h-4" />
                            </button>
                        </div>

                        <input
                            v-model="passwordForm.password_confirmation"
                            type="password"
                            required
                            minlength="8"
                            autocomplete="new-password"
                            placeholder="Ulangi password baru"
                            class="w-full h-11 px-4 border border-line-200 rounded-xl text-xs focus:border-violet-600 focus:outline-none"
                        />

                        <button
                            :disabled="isChangingPassword"
                            class="w-full h-10 rounded-xl bg-violet-600 text-white text-xs font-bold flex items-center justify-center gap-2 disabled:opacity-50"
                        >
                            <Loader2
                                v-if="isChangingPassword"
                                class="w-4 h-4 animate-spin"
                            />

                            Ubah Password
                        </button>
                    </form>

                    <p class="text-xs text-ink-500">
                        Perubahan yang berhasil disimpan tersimpan di server
                        akun Anda. Gunakan ekspor untuk membuat salinan data.
                    </p>

                    <!-- Export -->

                    <div class="space-y-2 pt-2">
                        <label
                            class="block text-[11px] font-bold text-ink-300 uppercase tracking-wider"
                        >
                            EXPORT DATA
                        </label>

                        <div class="grid grid-cols-2 gap-3">
                            <button
                                type="button"
                                :disabled="exporting"
                                @click="handleExport('csv')"
                                class="py-2.5 bg-rose-500 hover:bg-rose-600 text-white font-bold text-xs rounded-xl shadow-soft flex items-center justify-center gap-2 cursor-pointer transition-colors btn-bounce"
                            >
                                <FileSpreadsheet class="w-4 h-4" />

                                <span>CSV</span>
                            </button>

                            <button
                                type="button"
                                :disabled="exporting"
                                @click="handleExport('pdf')"
                                class="py-2.5 bg-rose-500 hover:bg-rose-600 text-white font-bold text-xs rounded-xl shadow-soft flex items-center justify-center gap-2 cursor-pointer transition-colors btn-bounce"
                            >
                                <FileText class="w-4 h-4" />

                                <span>Cetak / PDF</span>
                            </button>
                        </div>
                    </div>

                    <!-- Logout -->

                    <div class="pt-4 border-t border-line-200">
                        <button
                            type="button"
                            @click="handleLogout"
                            :disabled="isLoggingOut"
                            class="w-full h-11 bg-rose-50 hover:bg-rose-100 text-rose-600 font-bold text-xs rounded-xl border border-rose-200 btn-bounce cursor-pointer flex items-center justify-center gap-2 transition-colors disabled:opacity-50"
                        >
                            <Loader2
                                v-if="isLoggingOut"
                                class="w-4 h-4 animate-spin"
                            />

                            <LogOut v-else class="w-4 h-4" />

                            <span>Keluar dari Akun</span>
                        </button>
                        <button
                            type="button"
                            @click="openDeleteAccount"
                            class="w-full h-11 mt-3 text-rose-600 font-semibold text-xs rounded-xl hover:bg-rose-50 cursor-pointer"
                        >
                            Hapus akun dan semua data
                        </button>
                    </div>
                </div>
            </div>

            <!-- =======================================================
           RIGHT COLUMN
      ======================================================== -->

            <div class="lg:col-span-7 space-y-6">
                <!-- ================= PREFERENCES ================= -->

                <div
                    id="preferences"
                    class="settings-section bg-paper-0 border border-line-200 rounded-3xl p-6 shadow-soft space-y-5"
                >
                    <h2 class="font-display font-bold text-base text-ink-900">
                        Preferensi
                    </h2>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <!-- Currency -->

                        <div class="space-y-1.5">
                            <label
                                class="block text-[11px] font-bold text-ink-300 uppercase tracking-wider"
                            >
                                MATA UANG UTAMA
                            </label>

                            <div class="relative">
                                <select
                                    v-model="currency"
                                    aria-label="Mata uang utama"
                                    @change="savePreferences"
                                    class="w-full px-4 h-11 border border-line-200 rounded-xl bg-paper-0 focus:border-violet-600 text-xs font-semibold text-ink-900 focus:outline-none appearance-none cursor-pointer"
                                >
                                    <option value="IDR">IDR (Rp)</option>
                                </select>

                                <ChevronDown
                                    class="w-4 h-4 text-ink-400 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none"
                                />
                            </div>
                        </div>

                        <!-- Language -->

                        <div class="space-y-1.5">
                            <label
                                class="block text-[11px] font-bold text-ink-300 uppercase tracking-wider"
                            >
                                BAHASA
                            </label>

                            <div class="relative">
                                <select
                                    v-model="language"
                                    aria-label="Bahasa aplikasi"
                                    class="w-full px-4 h-11 border border-line-200 rounded-xl bg-paper-0 focus:border-violet-600 text-xs font-semibold text-ink-900 focus:outline-none appearance-none cursor-pointer"
                                >
                                    <option value="id">Bahasa Indonesia</option>
                                </select>

                                <ChevronDown
                                    class="w-4 h-4 text-ink-400 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- Theme -->

                    <div
                        class="theme-picker bg-violet-50/60 border border-violet-100 rounded-2xl p-4 flex items-center justify-between gap-4"
                    >
                        <div class="flex items-center gap-3 min-w-0">
                            <div
                                class="w-9 h-9 rounded-xl bg-violet-100 text-violet-600 flex items-center justify-center shrink-0"
                            >
                                <Moon v-if="theme === 'dark'" class="w-4 h-4" />

                                <Sun v-else class="w-4 h-4" />
                            </div>

                            <div class="min-w-0">
                                <h4
                                    class="font-display font-bold text-xs text-ink-900"
                                >
                                    Tema Tampilan
                                </h4>

                                <p class="text-[11px] text-ink-400 font-medium">
                                    Pilih tema terang atau gelap
                                </p>
                            </div>
                        </div>

                        <div
                            class="bg-paper-0 border border-line-200 p-1 rounded-xl flex items-center gap-1 shadow-soft shrink-0"
                        >
                            <button
                                type="button"
                                @click="applyTheme('light')"
                                class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all cursor-pointer"
                                :class="
                                    theme === 'light'
                                        ? 'bg-violet-100/80 text-violet-700 shadow-soft'
                                        : 'text-ink-400 hover:text-ink-900'
                                "
                            >
                                Terang
                            </button>

                            <button
                                type="button"
                                @click="applyTheme('dark')"
                                class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all cursor-pointer"
                                :class="
                                    theme === 'dark'
                                        ? 'bg-violet-600 text-white shadow-violet'
                                        : 'text-ink-400 hover:text-ink-900'
                                "
                            >
                                Gelap
                            </button>
                        </div>
                    </div>
                </div>

                <!-- =====================================================
             INTEGRATIONS
        ====================================================== -->

                <div
                    class="bg-paper-0 border border-line-200 rounded-3xl p-6 shadow-soft space-y-4"
                >
                    <div>
                        <h2
                            class="font-display font-bold text-base text-ink-900"
                        >
                            Integrasi
                        </h2>

                        <p class="text-xs text-ink-500 mt-1">
                            Hubungkan Ledger dengan layanan lain untuk membuat
                            pencatatan lebih cepat.
                        </p>
                    </div>

                    <router-link
                        to="/settings/email"
                        class="group flex items-center justify-between gap-4 p-4 rounded-2xl border border-line-200 bg-paper-0 hover:border-violet-300 hover:bg-violet-50/40 transition-all"
                    >
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-11 h-11 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
                                <Mail class="w-5 h-5" />
                            </div>
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <p class="font-display font-bold text-sm text-ink-900">Email transaksi</p>
                                    <span class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-700 text-[9px] font-bold uppercase tracking-wide">Gmail</span>
                                </div>
                                <p class="text-xs text-ink-500 mt-1 leading-relaxed">Baca notifikasi transaksi bank dan catat otomatis.</p>
                            </div>
                        </div>
                        <ChevronRight class="w-5 h-5 text-ink-300 group-hover:text-violet-600 group-hover:translate-x-0.5 transition-all shrink-0" />
                    </router-link>

                    <!-- WhatsApp -->

                    <router-link
                        to="/settings/whatsapp"
                        class="group flex items-center justify-between gap-4 p-4 rounded-2xl border border-line-200 bg-paper-0 hover:border-violet-300 hover:bg-violet-50/40 transition-all"
                    >
                        <div class="flex items-center gap-3 min-w-0">
                            <div
                                class="w-11 h-11 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0"
                            >
                                <MessageCircle class="w-5 h-5 stroke-[2.2]" />
                            </div>

                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <p
                                        class="font-display font-bold text-sm text-ink-900"
                                    >
                                        WhatsApp
                                    </p>

                                    <span
                                        class="px-2 py-0.5 rounded-full bg-violet-50 text-violet-600 text-[9px] font-bold uppercase tracking-wide"
                                    >
                                        Quick Add
                                    </span>
                                </div>

                                <p
                                    class="text-xs text-ink-500 mt-1 leading-relaxed"
                                >
                                    Catat transaksi langsung melalui chat
                                    WhatsApp.
                                </p>
                            </div>
                        </div>

                        <ChevronRight
                            class="w-5 h-5 text-ink-300 group-hover:text-violet-600 group-hover:translate-x-0.5 transition-all shrink-0"
                        />
                    </router-link>

                    <!-- Information -->

                    <div
                        class="rounded-2xl bg-violet-50/60 border border-violet-100 px-4 py-3"
                    >
                        <p class="text-[11px] leading-relaxed text-ink-500">
                            Setelah terhubung, kamu bisa mencatat transaksi
                            seperti
                            <span class="font-semibold text-ink-700">
                                “bensin 50rb bca”
                            </span>
                            langsung dari WhatsApp.
                        </p>
                    </div>
                </div>

                <!-- =====================================================
             CATEGORIES
        ====================================================== -->

                <div
                    class="bg-paper-0 border border-line-200 rounded-3xl p-6 shadow-soft space-y-4"
                >
                    <div class="flex items-center justify-between gap-4">
                        <h2
                            class="font-display font-bold text-base text-ink-900"
                        >
                            Kategori Transaksi
                        </h2>

                        <router-link
                            to="/categories"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-violet-600 text-white rounded-xl font-bold text-xs shadow-violet btn-bounce cursor-pointer shrink-0"
                        >
                            <Plus class="w-3.5 h-3.5 stroke-[2.5]" />

                            <span>Tambah Kategori</span>
                        </router-link>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                        <div
                            v-for="cat in categories.slice(0, 6)"
                            :key="cat.id"
                            class="bg-paper-0 border border-line-200 rounded-2xl p-3.5 flex items-center gap-3 shadow-soft hover:border-violet-300 transition-colors"
                        >
                            <div
                                class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0"
                                :style="{
                                    backgroundColor: `${cat.color || '#6C4CF1'}18`,
                                    color: cat.color || '#6C4CF1',
                                }"
                            >
                                <component
                                    :is="getCategoryIcon(cat.name)"
                                    class="w-4 h-4 stroke-[2.2]"
                                />
                            </div>

                            <span
                                class="font-display font-bold text-xs text-ink-900 truncate"
                            >
                                {{ cat.name }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div
            v-if="isDeleteAccountOpen"
            v-dialog="() => (isDeleteAccountOpen = false)"
            class="dialog-backdrop fixed inset-0 z-50 bg-ink-900/40 backdrop-blur-sm flex items-center justify-center p-4"
        >
            <form
                class="w-full max-w-md bg-paper-0 border border-line-200 rounded-3xl p-6 shadow-card space-y-4"
                aria-labelledby="delete-account-title"
                @submit.prevent="handleDeleteAccount"
            >
                <h2 id="delete-account-title" class="font-display font-bold text-lg text-ink-900">Hapus akun?</h2>
                <p class="text-sm text-ink-600">
                    Semua dompet, transaksi, anggaran, target, aset, tagihan, struk, serta koneksi WhatsApp dan Gmail akan dihapus permanen. Izin Gmail juga akan dicabut. Tindakan ini tidak bisa dibatalkan.
                </p>
                <div class="space-y-1.5">
                    <label for="delete-confirm-email" class="block text-[11px] font-bold text-ink-500 uppercase tracking-wider">Ketik email akun ({{ user?.email }})</label>
                    <input id="delete-confirm-email" v-model="deleteAccountForm.confirm_email" type="email" autocomplete="off" required class="w-full px-4 h-11 border border-line-200 rounded-xl bg-paper-0 focus:border-rose-500 focus:outline-none text-sm text-ink-900" />
                    <p v-if="deleteAccountErrors.confirm_email" class="text-xs text-expense-600">{{ deleteAccountErrors.confirm_email[0] }}</p>
                </div>
                <div class="space-y-1.5">
                    <label for="delete-password" class="block text-[11px] font-bold text-ink-500 uppercase tracking-wider">Password<span v-if="user?.google_linked" class="normal-case font-medium"> (opsional untuk akun Google)</span></label>
                    <input id="delete-password" v-model="deleteAccountForm.password" type="password" autocomplete="current-password" :required="!user?.google_linked" class="w-full px-4 h-11 border border-line-200 rounded-xl bg-paper-0 focus:border-rose-500 focus:outline-none text-sm text-ink-900" />
                    <p v-if="deleteAccountErrors.password" class="text-xs text-expense-600">{{ deleteAccountErrors.password[0] }}</p>
                </div>
                <div class="grid grid-cols-2 gap-3 pt-2">
                    <button type="button" class="h-11 bg-base-50 text-ink-600 font-semibold text-sm rounded-xl" @click="isDeleteAccountOpen = false">Batal</button>
                    <button type="submit" :disabled="isDeletingAccount" class="h-11 bg-expense-600 text-white font-semibold text-sm rounded-xl flex items-center justify-center gap-2 disabled:opacity-50">
                        <Loader2 v-if="isDeletingAccount" class="w-4 h-4 animate-spin" />
                        Hapus permanen
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
