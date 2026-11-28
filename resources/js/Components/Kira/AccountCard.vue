<script setup lang="ts">
import type { Account, MonthStats } from '@/types/kira';
import { computed } from 'vue';
import { cardStyle, institutionOf, institutions } from './catalog';
import { formatRM } from './format';
import InstitutionLogo from './InstitutionLogo.vue';

const props = defineProps<{
    account: Pick<
        Account,
        | 'name'
        | 'type'
        | 'institution'
        | 'card_theme'
        | 'balance_sen'
        | 'credit_limit_sen'
        | 'count_in_available_funds'
    >;
    stats?: MonthStats;
    /** Only the top strip will be visible, so the balance moves into it. */
    collapsed?: boolean;
}>();

const institution = computed(() => institutionOf(props.account));

const typeLabels = {
    bank: 'Bank',
    ewallet: 'E-wallet',
    cash: 'Cash',
    credit: 'Credit card',
};

// Avoid repeating the account name underneath itself.
const subtitle = computed(() => {
    const label = institutions[institution.value].label;

    return label.toLowerCase() === props.account.name.toLowerCase()
        ? typeLabels[props.account.type]
        : label;
});
</script>

<template>
    <article
        class="flex h-full min-h-[196px] w-full flex-col justify-between rounded-[24px] border border-white/10 p-4 text-left"
        :style="cardStyle(account.card_theme)"
    >
        <div class="flex items-center gap-3">
            <InstitutionLogo :code="institution" :size="40" />
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-semibold">
                    {{ account.name || 'Account name' }}
                </p>
                <p class="card-muted truncate text-xs">
                    {{ subtitle }}
                    <span v-if="!account.count_in_available_funds">
                        · Excluded
                    </span>
                </p>
            </div>
            <p v-if="collapsed" class="shrink-0 text-sm font-bold tabular-nums">
                {{ formatRM(account.balance_sen) }}
            </p>
            <slot name="handle" />
        </div>

        <div :class="collapsed ? 'invisible' : ''">
            <p class="text-3xl font-bold tabular-nums tracking-tight">
                {{ formatRM(account.balance_sen) }}
            </p>
            <p
                v-if="account.type === 'credit' && account.credit_limit_sen !== null"
                class="card-muted mt-0.5 text-xs tabular-nums"
            >
                Limit {{ formatRM(account.credit_limit_sen) }}
            </p>
        </div>

        <div v-if="stats" class="grid grid-cols-2 gap-3 text-xs" :class="collapsed ? 'invisible' : ''">
            <div>
                <p class="card-muted">Income this month</p>
                <p class="font-semibold tabular-nums">{{ formatRM(stats.income_sen) }}</p>
            </div>
            <div class="text-right">
                <p class="card-muted">Spent this month</p>
                <p class="font-semibold tabular-nums">{{ formatRM(stats.expense_sen) }}</p>
            </div>
        </div>
    </article>
</template>
