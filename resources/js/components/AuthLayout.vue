<script setup>
import BrandMark from "@/components/BrandMark.vue";
import { MessageCircle } from "@lucide/vue";
</script>

<template>
    <main class="auth-layout">
        <section class="auth-story" aria-label="Tentang Ledger">
            <router-link to="/login" class="auth-brand"><BrandMark />Ledger</router-link>
            <div class="flex flex-col gap-6">
                <h2>Catat sekali,<br />lihat <em>semuanya.</em></h2>
                <p>Uang masuk, jajan harian, sampai target liburan. Semua dompetmu rapi di satu tempat.</p>
                <div class="auth-preview" aria-hidden="true">
                    <div class="auth-preview-card">
                        <small>Total hartamu</small>
                        <b>Rp 37.858.200</b>
                        <div class="auth-preview-chips mt-3"><span>+Rp 26,1 jt bulan ini</span><span>8 dompet</span></div>
                    </div>
                    <div class="auth-preview-bubble"><MessageCircle /><span>kopi 28rb pakai gopay</span></div>
                    <div class="auth-preview-reply">Sip, Rp 28.000 dari GoPay sudah dicatat.</div>
                </div>
            </div>
            <p class="auth-story-footer">Gratis, privat, dan bisa dipasang di HP.</p>
        </section>
        <section class="auth-form-side">
            <router-link to="/login" class="auth-mobile-brand mb-8"><BrandMark />Ledger</router-link>
            <div class="auth-form-card"><slot /></div>
            <p class="auth-footer">Ledger · catatan keuangan pribadi</p>
        </section>
    </main>
</template>
