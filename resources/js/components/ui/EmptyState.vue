<script setup>
// Illustrated empty state in the dark palette. `art` picks the drawing.
defineProps({
    art: { type: String, default: "list" },
    title: { type: String, required: true },
    text: { type: String, default: "" },
    compact: { type: Boolean, default: false },
});
</script>

<template>
    <div class="empty-state" :class="{ 'is-compact': compact }">
        <svg v-if="!compact" class="empty-art" viewBox="0 0 260 200" aria-hidden="true">
            <defs>
                <linearGradient id="ea-hill" x1="0" y1="0" x2="1" y2="1">
                    <stop offset="0" stop-color="#1D6B5A" />
                    <stop offset="1" stop-color="#0E3B33" />
                </linearGradient>
            </defs>
            <circle cx="130" cy="104" r="92" fill="var(--surface)" />
            <circle cx="130" cy="104" r="92" fill="none" stroke="var(--line)" stroke-dasharray="4 6" />
            <template v-if="art === 'goal'">
                <path d="M30 176 Q90 66 150 116 T240 176 Z" fill="url(#ea-hill)" />
                <path d="M30 176 Q90 66 150 116" fill="none" stroke="#2F8C6F" stroke-width="2" />
                <rect x="104" y="40" width="4" height="62" rx="2" fill="var(--ink)" />
                <path d="M108 42h40l-10 12 10 12h-40z" fill="#C4F25A" />
                <ellipse cx="190" cy="166" rx="26" ry="7" fill="#C4F25A" />
                <rect x="164" y="148" width="52" height="18" fill="#9BC93D" />
                <ellipse cx="190" cy="148" rx="26" ry="7" fill="#C4F25A" />
                <rect x="170" y="132" width="40" height="16" fill="#9BC93D" />
                <ellipse cx="190" cy="132" rx="20" ry="6" fill="#D8FA8C" />
            </template>
            <template v-else-if="art === 'wallet'">
                <rect x="58" y="64" width="144" height="92" rx="20" fill="url(#ea-hill)" />
                <rect x="70" y="52" width="120" height="30" rx="12" fill="#3B8FC2" opacity=".85" />
                <rect x="58" y="80" width="144" height="76" rx="20" fill="url(#ea-hill)" />
                <rect x="150" y="104" width="52" height="28" rx="14" fill="#0A0C0F" opacity=".5" />
                <circle cx="168" cy="118" r="6" fill="#C4F25A" />
                <path d="M78 136h44" stroke="#CFE9E0" stroke-width="4" stroke-linecap="round" opacity=".6" />
            </template>
            <template v-else-if="art === 'budget'">
                <circle cx="130" cy="104" r="54" fill="none" stroke="var(--surface-3)" stroke-width="16" />
                <path d="M130 50 A54 54 0 0 1 180 124" fill="none" stroke="#C4F25A" stroke-width="16" stroke-linecap="round" />
                <path d="M180 124 A54 54 0 0 1 112 155" fill="none" stroke="#9CC3E0" stroke-width="16" stroke-linecap="round" />
                <path d="M112 155 A54 54 0 0 1 84 80" fill="none" stroke="#E0B57E" stroke-width="16" stroke-linecap="round" />
                <circle cx="130" cy="104" r="22" fill="var(--surface-2)" />
            </template>
            <template v-else-if="art === 'bill'">
                <path d="M86 46h88v120l-14-9-15 9-15-9-15 9-15-9-14 9z" fill="var(--surface-2)" stroke="var(--line-strong)" />
                <path d="M104 78h52M104 98h52M104 118h30" stroke="var(--muted)" stroke-width="5" stroke-linecap="round" />
                <circle cx="176" cy="140" r="24" fill="#C4F25A" />
                <path d="M165 140l8 8 15-16" fill="none" stroke="#0A0C0F" stroke-width="5" stroke-linecap="round" stroke-linejoin="round" />
            </template>
            <template v-else-if="art === 'chart'">
                <path d="M60 150V60M60 150h140" stroke="var(--line-strong)" stroke-width="3" stroke-linecap="round" />
                <path d="M68 132l32-26 26 14 34-38 32 12" fill="none" stroke="#C4F25A" stroke-width="5" stroke-linecap="round" stroke-linejoin="round" />
                <circle cx="192" cy="94" r="7" fill="#0A0C0F" stroke="#C4F25A" stroke-width="4" />
                <rect x="84" y="138" width="14" height="12" rx="3" fill="#9CC3E0" />
                <rect x="120" y="130" width="14" height="20" rx="3" fill="#9CC3E0" />
                <rect x="156" y="122" width="14" height="28" rx="3" fill="#9CC3E0" />
            </template>
            <template v-else-if="art === 'people'">
                <circle cx="104" cy="88" r="22" fill="#9CC3E0" />
                <path d="M66 156c0-24 17-40 38-40s38 16 38 40z" fill="#1F5F8B" />
                <circle cx="158" cy="80" r="20" fill="#C4F25A" />
                <path d="M124 156c0-24 15-38 34-38s34 14 34 38z" fill="url(#ea-hill)" />
            </template>
            <template v-else-if="art === 'search'">
                <circle cx="118" cy="96" r="36" fill="none" stroke="var(--ink)" stroke-width="8" />
                <path d="M144 122l30 30" stroke="#C4F25A" stroke-width="12" stroke-linecap="round" />
                <path d="M104 90h28" stroke="var(--muted)" stroke-width="5" stroke-linecap="round" />
            </template>
            <template v-else>
                <rect x="66" y="54" width="128" height="26" rx="13" fill="var(--surface-2)" />
                <rect x="66" y="90" width="128" height="26" rx="13" fill="var(--surface-2)" />
                <rect x="66" y="126" width="128" height="26" rx="13" fill="var(--surface-2)" />
                <circle cx="82" cy="67" r="7" fill="#FFB4A6" />
                <circle cx="82" cy="103" r="7" fill="#9CC3E0" />
                <circle cx="82" cy="139" r="7" fill="#C4F25A" />
                <path d="M98 67h46M98 103h62M98 139h38" stroke="var(--faint)" stroke-width="5" stroke-linecap="round" />
            </template>
            <circle cx="52" cy="54" r="3" fill="#C4F25A" />
            <circle cx="210" cy="62" r="2" fill="var(--muted)" />
            <circle cx="222" cy="100" r="3" fill="#2F8C6F" />
        </svg>
        <h2>{{ title }}</h2>
        <p v-if="text">{{ text }}</p>
        <div v-if="$slots.default" class="empty-actions"><slot /></div>
    </div>
</template>
