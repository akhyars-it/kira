<script setup lang="ts">
/**
 * Offline, hand-drawn emblems in each brand's colours. They are simplified marks
 * for telling accounts apart, not official artwork.
 */
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{ code: string | null | undefined; size?: number }>(),
    { size: 36 },
);

/** Provider names stored on commitments share the same artwork. */
const aliases: Record<string, string> = {
    'tiktok paylater': 'tiktok',
    spaylater: 'spaylater',
    atome: 'atome',
    'grab paylater': 'grab_paylater',
    'boost payflex': 'boost_payflex',
    tnb: 'tnb',
    unifi: 'unifi',
    ptptn: 'ptptn',
    maybank: 'maybank',
};

const key = computed(() => {
    const code = (props.code ?? 'other').toLowerCase();

    return aliases[code] ?? code;
});

/** Emblems that are a brand colour behind a short word. */
const words: Record<string, { bg: string; fg: string; text: string; accent?: string }> = {
    rhb: { bg: '#0284C7', fg: '#FFFFFF', text: 'RHB', accent: '#EF4444' },
    hlb: { bg: '#1E3A8A', fg: '#FFFFFF', text: 'HLB', accent: '#DC2626' },
    gxbank: { bg: '#6D28D9', fg: '#BEF264', text: 'GX', accent: '#BEF264' },
    grabpay: { bg: '#00B14F', fg: '#FFFFFF', text: 'Grab' },
    grab_paylater: { bg: '#00B14F', fg: '#FFFFFF', text: 'Grab', accent: '#FFFFFF' },
    tnb: { bg: '#1D4ED8', fg: '#FFFFFF', text: 'TNB', accent: '#EF4444' },
    unifi: { bg: '#F26522', fg: '#FFFFFF', text: 'unifi' },
    ptptn: { bg: '#1E40AF', fg: '#FFFFFF', text: 'PTPTN', accent: '#FACC15' },
};

const word = computed(() => words[key.value]);

const fontSize = (text: string) => (text.length > 4 ? 9.5 : text.length > 2 ? 13 : 17);

const label = computed(() => key.value.replace(/_/g, ' '));
</script>

<template>
    <svg
        :width="size"
        :height="size"
        viewBox="0 0 40 40"
        role="img"
        :aria-label="`${label} logo`"
        class="shrink-0"
    >
        <template v-if="key === 'mae' || key === 'maybank'">
            <rect width="40" height="40" rx="11" fill="#FFCC00" />
            <path d="M20 6 32 10v9c0 8-5 13-12 15C13 32 8 27 8 19v-9Z" fill="#111111" />
            <path d="m12 14 7 3m9-3-7 3M12 20l6 2m10-2-6 2M16 26l4 3 4-3" stroke="#FFCC00" stroke-width="2.2" stroke-linecap="round" fill="none" />
        </template>

        <template v-else-if="key === 'tng'">
            <rect width="40" height="40" rx="11" fill="#005ABE" />
            <path d="M8 15a14 14 0 0 1 24 0" stroke="#FFE600" stroke-width="3" fill="none" stroke-linecap="round" />
            <text x="20" y="29" text-anchor="middle" font-size="13" font-weight="800" fill="#FFFFFF" font-family="system-ui, sans-serif">TnG</text>
        </template>

        <template v-else-if="key === 'bank_islam'">
            <rect width="40" height="40" rx="11" fill="#B91C1C" />
            <g fill="#FFFFFF">
                <rect x="11" y="11" width="18" height="18" />
                <rect x="11" y="11" width="18" height="18" transform="rotate(45 20 20)" />
            </g>
            <circle cx="20" cy="20" r="5" fill="#B91C1C" />
        </template>

        <template v-else-if="key === 'cimb'">
            <rect width="40" height="40" rx="11" fill="#DC2626" />
            <path d="M14 7h12l7 7v12l-7 7H14l-7-7V14Z" fill="#FFFFFF" />
            <path d="m15 13 12 7-12 7 4-7Z" fill="#DC2626" />
        </template>

        <template v-else-if="key === 'public_bank'">
            <rect width="40" height="40" rx="11" fill="#FFFFFF" stroke="#E2E8F0" />
            <circle cx="20" cy="20" r="14" fill="#DC2626" />
            <text x="20" y="25" text-anchor="middle" font-size="13" font-weight="800" fill="#FFFFFF" font-family="system-ui, sans-serif">PB</text>
        </template>

        <template v-else-if="key === 'boost' || key === 'boost_payflex'">
            <rect width="40" height="40" rx="11" fill="#E11D48" />
            <path d="M23 6 11 23h8l-2 11 12-17h-8Z" fill="#FFFFFF" />
            <circle v-if="key === 'boost_payflex'" cx="31" cy="31" r="4" fill="#FDE047" />
        </template>

        <template v-else-if="key === 'kwsp'">
            <rect width="40" height="40" rx="11" fill="#0B2A5B" />
            <path d="M20 6 32 11v8c0 7-5 12-12 15C13 31 8 26 8 19v-8Z" fill="#FFFFFF" />
            <path d="M11 17h18v6H11Z" fill="#C8102E" />
            <path d="M14 27h12" stroke="#0B2A5B" stroke-width="2.5" />
        </template>

        <template v-else-if="key === 'asb'">
            <rect width="40" height="40" rx="11" fill="#1D4ED8" />
            <path d="M6 15c8-10 20-10 28 0" stroke="#EF4444" stroke-width="4" fill="none" stroke-linecap="round" />
            <text x="20" y="29" text-anchor="middle" font-size="9.5" font-weight="800" fill="#FFFFFF" font-family="system-ui, sans-serif">ASNB</text>
        </template>

        <template v-else-if="key === 'tabung_haji'">
            <rect width="40" height="40" rx="11" fill="#047857" />
            <path d="M9 31v-8c0-7 6-9 11-15 5 6 11 8 11 15v8Z" fill="#FBBF24" />
            <path d="M16 31v-6a4 4 0 0 1 8 0v6Z" fill="#047857" />
        </template>

        <template v-else-if="key === 'versa'">
            <rect width="40" height="40" rx="11" fill="#0D9488" />
            <path d="M10 11h7l3 12 3-12h7l-7 19h-6Z" fill="#FFFFFF" />
        </template>

        <template v-else-if="key === 'sspn'">
            <rect width="40" height="40" rx="11" fill="#1D4ED8" />
            <path d="M20 7 33 13 20 19 7 13Z" fill="#FACC15" />
            <text x="20" y="31" text-anchor="middle" font-size="10" font-weight="800" fill="#FFFFFF" font-family="system-ui, sans-serif">SSPN</text>
        </template>

        <template v-else-if="key === 'cash'">
            <rect width="40" height="40" rx="11" fill="#059669" />
            <rect x="7" y="12" width="26" height="16" rx="3" fill="none" stroke="#FFFFFF" stroke-width="2.5" />
            <circle cx="20" cy="20" r="4" fill="#FFFFFF" />
        </template>

        <template v-else-if="key === 'credit'">
            <rect width="40" height="40" rx="11" fill="#0B0B0E" />
            <rect x="7" y="11" width="26" height="18" rx="3" fill="none" stroke="#FFFFFF" stroke-width="2.2" />
            <path d="M7 17h26" stroke="#FFFFFF" stroke-width="3" />
            <path d="M11 24h7" stroke="#FFFFFF" stroke-width="2" />
        </template>

        <template v-else-if="key === 'tiktok'">
            <rect width="40" height="40" rx="11" fill="#010101" />
            <g fill="none" stroke-width="4" stroke-linecap="round">
                <path d="M21 9v16a6 6 0 1 1-6-6M21 9c1 5 4 7 8 7" stroke="#25F4EE" transform="translate(-1.5 -1)" />
                <path d="M21 9v16a6 6 0 1 1-6-6M21 9c1 5 4 7 8 7" stroke="#FE2C55" transform="translate(1.5 1)" />
                <path d="M21 9v16a6 6 0 1 1-6-6M21 9c1 5 4 7 8 7" stroke="#FFFFFF" />
            </g>
        </template>

        <template v-else-if="key === 'spaylater'">
            <rect width="40" height="40" rx="11" fill="#EE4D2D" />
            <path d="M10 14h20l-2 20H12Z" fill="#FFFFFF" />
            <path d="M15 16v-3a5 5 0 0 1 10 0v3" stroke="#FFFFFF" stroke-width="2.4" fill="none" />
            <text x="20" y="30" text-anchor="middle" font-size="13" font-weight="800" fill="#EE4D2D" font-family="system-ui, sans-serif">S</text>
        </template>

        <template v-else-if="key === 'atome'">
            <rect width="40" height="40" rx="11" fill="#D9F99D" />
            <path d="M20 8 32 32h-7l-5-11-5 11H8Z" fill="#09090B" />
        </template>

        <template v-else-if="word">
            <rect width="40" height="40" rx="11" :fill="word.bg" />
            <path v-if="word.accent" d="M10 31h20" :stroke="word.accent" stroke-width="3" stroke-linecap="round" />
            <text x="20" y="25" text-anchor="middle" :font-size="fontSize(word.text)" font-weight="800" :fill="word.fg" font-family="system-ui, sans-serif">{{ word.text }}</text>
        </template>

        <template v-else>
            <rect width="40" height="40" rx="11" fill="#475569" />
            <path d="M9 13h19a3 3 0 0 1 3 3v12a3 3 0 0 1-3 3H12a3 3 0 0 1-3-3Zm0 0 16-4v4" stroke="#FFFFFF" stroke-width="2.2" fill="none" stroke-linejoin="round" />
            <circle cx="25" cy="22" r="2" fill="#FFFFFF" />
        </template>
    </svg>
</template>
