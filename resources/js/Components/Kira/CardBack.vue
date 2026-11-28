<script setup lang="ts">
import type { Account, Category } from '@/types/kira';
import { useForm } from '@inertiajs/vue3';
import { ArrowLeftRight, Plus, Undo2 } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import { cardBackground, institutionOf, institutions } from './catalog';
import CategoryIcon from './CategoryIcon.vue';
import { parseSen, todayISO } from './format';
import InstitutionLogo from './InstitutionLogo.vue';

const props = defineProps<{
    account: Account;
    accounts: Account[];
    categories: Category[];
}>();

const emit = defineEmits<{ done: [] }>();

const mode = ref<'expense' | 'transfer'>('expense');

const expenseCategories = computed(() =>
    props.categories.filter((category) => category.kind === 'expense'),
);

const targets = computed(() =>
    props.accounts.filter((account) => account.id !== props.account.id),
);

const form = useForm({
    amount_rm: '',
    note: '',
    category_id: expenseCategories.value[0]?.id ?? null,
    to_account_id: targets.value[0]?.id ?? null,
});

watch(mode, () => form.clearErrors());

const error = computed(() => Object.values(form.errors)[0]);

const submit = () => {
    const isTransfer = mode.value === 'transfer';

    form.transform((data) => {
        const fallback = isTransfer
            ? `Transfer to ${targets.value.find((a) => a.id === data.to_account_id)?.name ?? 'account'}`
            : (expenseCategories.value.find((c) => c.id === data.category_id)?.name ?? 'Expense');

        return {
            type: mode.value,
            account_id: props.account.id,
            to_account_id: isTransfer ? data.to_account_id : null,
            category_id: isTransfer ? null : data.category_id,
            amount_sen: parseSen(data.amount_rm),
            merchant_or_note: data.note.trim() || fallback,
            transacted_on: todayISO(),
        };
    }).post('/transactions', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('amount_rm', 'note');
            emit('done');
        },
    });
};

const background = computed(() => {
    const institution = institutionOf(props.account);

    return cardBackground(props.account.card_theme, institutions[institution].glow);
});
</script>

<template>
    <form
        class="flex h-full w-full touch-pan-y flex-col gap-2.5 overflow-y-auto rounded-[24px] border border-white/10 p-4 text-white"
        :style="{ background }"
        novalidate
        @submit.prevent="submit"
    >
        <div class="flex items-center gap-2">
            <InstitutionLogo :code="institutionOf(account)" :size="28" />
            <p class="min-w-0 flex-1 truncate text-sm font-semibold">{{ account.name }}</p>
            <button type="button" class="flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-2 text-xs font-semibold" @click="emit('done')">
                <Undo2 class="h-3.5 w-3.5" /> Flip back
            </button>
        </div>

        <div class="grid grid-cols-2 gap-1 rounded-full bg-white/10 p-1">
            <button
                v-for="tab in [
                    { id: 'expense' as const, label: 'Quick Expense', icon: Plus },
                    { id: 'transfer' as const, label: 'Transfer to Account', icon: ArrowLeftRight },
                ]"
                :key="tab.id"
                type="button"
                class="flex items-center justify-center gap-1.5 rounded-full py-1.5 text-xs font-bold"
                :class="mode === tab.id ? 'bg-white text-ink' : 'text-slate-200'"
                :aria-pressed="mode === tab.id"
                @click="mode = tab.id"
            >
                <component :is="tab.icon" class="h-3.5 w-3.5" /> {{ tab.label }}
            </button>
        </div>

        <label class="flex items-center gap-2 rounded-2xl bg-white/10 px-3">
            <span class="text-sm font-bold text-slate-300">RM</span>
            <input
                v-model="form.amount_rm"
                type="text"
                inputmode="decimal"
                placeholder="0.00"
                aria-label="Amount in ringgit"
                class="min-w-0 flex-1 border-0 bg-transparent px-0 py-2 text-2xl font-bold tabular-nums placeholder:text-slate-400 focus:ring-0"
            />
        </label>

        <input
            v-model="form.note"
            type="text"
            maxlength="255"
            placeholder="Note (optional)"
            aria-label="Note"
            class="w-full rounded-2xl border-0 bg-white/10 px-3 py-2 text-sm placeholder:text-slate-300 focus:ring-2 focus:ring-white"
        />

        <div class="no-scrollbar flex shrink-0 gap-2 overflow-x-auto" data-no-swipe>
            <template v-if="mode === 'expense'">
                <button
                    v-for="category in expenseCategories"
                    :key="category.id"
                    type="button"
                    class="flex shrink-0 items-center gap-1.5 rounded-full px-3 py-2 text-xs font-semibold"
                    :class="form.category_id === category.id ? 'bg-white text-ink' : 'bg-white/10'"
                    :aria-pressed="form.category_id === category.id"
                    @click="form.category_id = category.id"
                >
                    <CategoryIcon :icon="category.icon" :name="category.name" bare class="h-3.5 w-3.5" />
                    {{ category.name }}
                </button>
            </template>
            <template v-else>
                <button
                    v-for="target in targets"
                    :key="target.id"
                    type="button"
                    class="flex shrink-0 items-center gap-1.5 rounded-full py-1 pl-1 pr-3 text-xs font-semibold"
                    :class="form.to_account_id === target.id ? 'bg-white text-ink' : 'bg-white/10'"
                    :aria-pressed="form.to_account_id === target.id"
                    @click="form.to_account_id = target.id"
                >
                    <InstitutionLogo :code="institutionOf(target)" :size="26" />
                    {{ target.name }}
                </button>
                <p v-if="!targets.length" class="py-2 text-xs text-slate-300">Add another account first.</p>
            </template>
        </div>

        <p v-if="error" class="text-xs font-semibold text-red-300" role="alert">{{ error }}</p>

        <button
            type="submit"
            class="mt-auto min-h-[42px] shrink-0 rounded-full bg-white text-sm font-bold text-ink disabled:opacity-50"
            :disabled="form.processing || (mode === 'transfer' && !targets.length)"
        >
            {{ form.processing ? 'Saving…' : mode === 'expense' ? 'Save expense' : 'Transfer to Another Account' }}
        </button>
    </form>
</template>
