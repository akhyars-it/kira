<script setup lang="ts">
import type { Account } from '@/types/kira';
import { institutionOf } from './catalog';
import InstitutionLogo from './InstitutionLogo.vue';

defineProps<{
    accounts: Account[];
    label?: string;
    /** Label of an extra "no account" pill, when allowed. */
    noneLabel?: string;
    error?: string;
}>();

const model = defineModel<number | null>({ required: true });
</script>

<template>
    <fieldset class="min-w-0">
        <legend v-if="label" class="section-label mb-2">{{ label }}</legend>
        <div class="no-scrollbar -mx-1 flex gap-2 overflow-x-auto px-1 py-1">
            <button
                v-if="noneLabel"
                type="button"
                class="pill min-h-[44px]"
                :class="model === null ? 'bg-ink text-white' : ''"
                :aria-pressed="model === null"
                @click="model = null"
            >
                {{ noneLabel }}
            </button>
            <button
                v-for="account in accounts"
                :key="account.id"
                type="button"
                class="pill min-h-[44px] pl-2"
                :class="model === account.id ? 'bg-ink text-white' : ''"
                :aria-pressed="model === account.id"
                @click="model = account.id"
            >
                <InstitutionLogo :code="institutionOf(account)" :size="28" />
                {{ account.name }}
            </button>
        </div>
        <p v-if="!accounts.length && !noneLabel" class="text-xs text-slate-600">No accounts available.</p>
        <p v-if="error" class="field-error">{{ error }}</p>
    </fieldset>
</template>
