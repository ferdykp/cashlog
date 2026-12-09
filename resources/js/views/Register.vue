<!-- resources/js/views/Register.vue -->
<script setup>
import AuthLayout from "@/components/AuthLayout.vue";
import { ref, computed } from "vue";
import { useRouter } from "vue-router";
import { useAuthStore } from "@/stores/auth";
import {
    User,
    Mail,
    Lock,
    Eye,
    EyeOff,
    AlertCircle,
    CheckCircle2,
    XCircle,
} from "@lucide/vue";

const router = useRouter();
const authStore = useAuthStore();

const showPassword = ref(false);
const showPasswordConfirm = ref(false);

const form = ref({
    name: "",
    email: "",
    password: "",
    password_confirmation: "",
});

const isLoading = ref(false);
const errors = ref({});
const generalError = ref("");

// REALTIME VALIDATIONS (COMPUTED)
const isMinLength = computed(() => form.value.password.length >= 8);

const isPasswordMatch = computed(() => {
    if (!form.value.password_confirmation) return null;
    return form.value.password === form.value.password_confirmation;
});

const isFormValid = computed(() => {
    return (
        form.value.name.trim() !== "" &&
        form.value.email.trim() !== "" &&
        isMinLength.value &&
        isPasswordMatch.value === true
    );
});

async function handleSubmit() {
    if (isLoading.value) return;
    if (!isFormValid.value) return;

    isLoading.value = true;
    errors.value = {};
    generalError.value = "";

    try {
        await authStore.register(form.value);
        await router.push("/dashboard");
    } catch (err) {
        if (err.response?.status === 422) {
            errors.value = err.response.data.errors || {};
        } else {
            generalError.value =
                err.response?.data?.message ||
                "Gagal mendaftar. Silakan coba beberapa saat lagi.";
        }
    } finally {
        isLoading.value = false;
    }
}
</script>

<template>
    <AuthLayout>
        <div class="space-y-6">
            <!-- Header v2.0 -->
            <div class="space-y-3 text-center">
                <h1
                    class="font-display text-2xl md:text-3xl font-bold text-ink-900"
                >
                    Mulai dengan langkah sederhana
                </h1>
                <p class="text-ink-600 text-sm font-medium">
                    Buat akun, tambahkan dompet, lalu catat transaksi pertama
                    Anda.
                </p>
            </div>

            <!-- Alert General Error -->
            <div
                v-if="generalError"
                class="p-3 bg-expense-100 border border-expense-600/20 text-expense-600 text-xs rounded-sm flex items-start gap-2"
            >
                <AlertCircle class="w-4 h-4 shrink-0 mt-0.5" />
                <span>{{ generalError }}</span>
            </div>

            <!-- Form -->
            <form @submit.prevent="handleSubmit" class="space-y-4">
                <!-- Field Name -->
                <div class="space-y-1">
                    <label
                        for="name"
                        class="block text-xs font-semibold text-ink-600"
                        >Nama Lengkap</label
                    >
                    <div class="relative flex items-center">
                        <User
                            class="absolute left-3 w-4 h-4 text-ink-600 pointer-events-none"
                        />
                        <input
                            id="name"
                            autocomplete="name"
                            v-model="form.name"
                            type="text"
                            required
                            placeholder="Nama Anda"
                            :class="
                                errors.name
                                    ? 'border-expense-600'
                                    : 'border-line-200'
                            "
                            class="w-full pl-9 pr-3 h-10 border rounded-sm bg-base-50 focus:bg-paper-0 focus:border-violet-600 focus:outline-none text-sm text-ink-900 transition-colors placeholder:text-ink-300"
                        />
                    </div>
                    <p
                        v-if="errors.name"
                        class="text-xs text-expense-600 font-medium pt-0.5"
                    >
                        {{ errors.name[0] }}
                    </p>
                </div>

                <!-- Field Email -->
                <div class="space-y-1">
                    <label
                        for="email"
                        class="block text-xs font-semibold text-ink-600"
                        >Alamat Email</label
                    >
                    <div class="relative flex items-center">
                        <Mail
                            class="absolute left-3 h-4 w-4 text-ink-600 pointer-events-none"
                        />
                        <input
                            id="email"
                            autocomplete="email"
                            v-model="form.email"
                            type="email"
                            required
                            placeholder="nama@email.com"
                            :class="
                                errors.email
                                    ? 'border-expense-600'
                                    : 'border-line-200'
                            "
                            class="w-full pl-9 pr-3 h-10 border rounded-sm bg-base-50 focus:bg-paper-0 focus:border-violet-600 focus:outline-none text-sm text-ink-900 transition-colors placeholder:text-ink-300"
                        />
                    </div>
                    <p
                        v-if="errors.email"
                        class="text-xs text-expense-600 font-medium pt-0.5"
                    >
                        {{ errors.email[0] }}
                    </p>
                </div>

                <!-- Field kata sandi -->
                <div class="space-y-1">
                    <label
                        for="password"
                        class="block text-xs font-semibold text-ink-600"
                        >Kata sandi</label
                    >
                    <div class="relative flex items-center">
                        <Lock
                            class="absolute left-3 h-4 w-4 text-ink-600 pointer-events-none"
                        />
                        <input
                            id="password"
                            autocomplete="new-password"
                            v-model="form.password"
                            :type="showPassword ? 'text' : 'password'"
                            required
                            placeholder="Minimal 8 karakter"
                            :class="
                                errors.password
                                    ? 'border-expense-600'
                                    : 'border-line-200'
                            "
                            class="w-full pl-9 pr-10 h-10 border rounded-sm bg-base-50 focus:bg-paper-0 focus:border-violet-600 focus:outline-none text-sm text-ink-900 transition-colors placeholder:text-ink-300"
                        />
                        <button
                            type="button"
                            @click="showPassword = !showPassword"
                            :aria-label="
                                showPassword
                                    ? 'Sembunyikan kata sandi'
                                    : 'Tampilkan kata sandi'
                            "
                            class="absolute right-3 text-ink-600 hover:text-ink-900 focus:outline-none cursor-pointer"
                        >
                            <EyeOff v-if="showPassword" class="w-4 h-4" />
                            <Eye v-else class="w-4 h-4" />
                        </button>
                    </div>

                    <!-- Realtime Indicator: Minimal 8 Karakter -->
                    <div
                        v-if="form.password"
                        class="flex items-center gap-1.5 pt-1 text-xs"
                    >
                        <CheckCircle2
                            v-if="isMinLength"
                            class="w-3.5 h-3.5 text-income-600 shrink-0"
                        />
                        <XCircle
                            v-else
                            class="w-3.5 h-3.5 text-expense-600 shrink-0"
                        />
                        <span
                            :class="
                                isMinLength
                                    ? 'text-income-600'
                                    : 'text-expense-600'
                            "
                            class="font-medium"
                        >
                            Minimal 8 karakter
                        </span>
                    </div>

                    <p
                        v-if="errors.password"
                        class="text-xs text-expense-600 font-medium pt-0.5"
                    >
                        {{ errors.password[0] }}
                    </p>
                </div>

                <!-- Field Confirm kata sandi -->
                <div class="space-y-1">
                    <label
                        for="password_confirmation"
                        class="block text-xs font-semibold text-ink-600"
                    >
                        Konfirmasi kata sandi
                    </label>
                    <div class="relative flex items-center">
                        <Lock
                            class="absolute left-3 h-4 w-4 text-ink-600 pointer-events-none"
                        />
                        <input
                            id="password_confirmation"
                            autocomplete="new-password"
                            v-model="form.password_confirmation"
                            :type="showPasswordConfirm ? 'text' : 'password'"
                            required
                            placeholder="Ulangi password"
                            :class="{
                                'border-line-200': isPasswordMatch === null,
                                'border-income-600': isPasswordMatch === true,
                                'border-expense-600': isPasswordMatch === false,
                            }"
                            class="w-full pl-9 pr-10 h-10 border rounded-sm bg-base-50 focus:bg-paper-0 focus:border-violet-600 focus:outline-none text-sm text-ink-900 transition-colors placeholder:text-ink-300"
                        />
                        <button
                            type="button"
                            @click="showPasswordConfirm = !showPasswordConfirm"
                            :aria-label="
                                showPasswordConfirm
                                    ? 'Sembunyikan kata sandi'
                                    : 'Tampilkan kata sandi'
                            "
                            class="absolute right-3 text-ink-600 hover:text-ink-900 focus:outline-none cursor-pointer"
                        >
                            <EyeOff
                                v-if="showPasswordConfirm"
                                class="w-4 h-4"
                            />
                            <Eye v-else class="w-4 h-4" />
                        </button>
                    </div>

                    <!-- Realtime Indicator: Match kata sandi -->
                    <div
                        v-if="form.password_confirmation"
                        class="flex items-center gap-1.5 pt-1 text-xs"
                    >
                        <template v-if="isPasswordMatch">
                            <CheckCircle2
                                class="w-3.5 h-3.5 text-income-600 shrink-0"
                            />
                            <span class="text-income-600 font-medium"
                                >Kata sandi cocok</span
                            >
                        </template>
                        <template v-else>
                            <XCircle
                                class="w-3.5 h-3.5 text-expense-600 shrink-0"
                            />
                            <span class="text-expense-600 font-medium"
                                >Kata sandi belum cocok</span
                            >
                        </template>
                    </div>
                </div>

                <!-- Submit Button -->
                <button
                    type="submit"
                    :disabled="isLoading || !isFormValid"
                    class="w-full h-11 bg-violet-600 text-white font-semibold text-sm rounded-md shadow-violet btn-bounce disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer flex items-center justify-center mt-2"
                >
                    <span v-if="!isLoading">Daftar Akun</span>
                    <span v-else class="text-xs">Memproses...</span>
                </button>
            </form>

            <div class="space-y-4">
                <div class="flex items-center gap-3 text-xs text-ink-300">
                    <span class="h-px flex-1 bg-line-200" />
                    <span>atau daftar lebih cepat</span>
                    <span class="h-px flex-1 bg-line-200" />
                </div>
                <a
                    href="/auth/google/redirect?intent=login"
                    class="w-full min-h-11 border border-line-200 rounded-md bg-paper-0 text-ink-900 font-medium text-sm hover:bg-paper-50 transition-colors flex items-center justify-center gap-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-indigo-600"
                >
                    <svg aria-hidden="true" viewBox="0 0 48 48" class="w-5 h-5">
                        <path fill="#4285F4" d="M43.6 24.5c0-1.4-.1-2.8-.4-4.1H24v7.8h11a9.4 9.4 0 0 1-4.1 6.2v5.1h6.7c3.9-3.6 6-8.8 6-15z" />
                        <path fill="#34A853" d="M24 44c5.5 0 10.1-1.8 13.5-4.8l-6.7-5.1c-1.8 1.2-4 1.9-6.8 1.9-5.2 0-9.7-3.5-11.3-8.2H5.8v5.2A20 20 0 0 0 24 44z" />
                        <path fill="#FBBC05" d="M12.7 27.8a12 12 0 0 1 0-7.6V15H5.8a20 20 0 0 0 0 18z" />
                        <path fill="#EA4335" d="M24 12.1c3 0 5.7 1 7.8 3.1l5.9-5.9C34.1 6.1 29.5 4 24 4A20 20 0 0 0 5.8 15l6.9 5.2c1.6-4.7 6.1-8.1 11.3-8.1z" />
                    </svg>
                    Daftar dengan Google
                </a>
                <p class="text-center text-xs text-ink-600">
                    Kami akan mengirim kode verifikasi ke email Google Anda.
                </p>
            </div>

            <!-- Footer Link -->
            <div
                class="pt-4 border-t border-line-200 text-center text-xs text-ink-600"
            >
                Sudah memiliki akun?
                <router-link
                    to="/login"
                    class="text-violet-600 font-bold hover:underline ml-1"
                >
                    Masuk di sini
                </router-link>
            </div>
        </div>
    </AuthLayout>
</template>
