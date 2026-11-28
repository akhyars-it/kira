<script setup lang="ts">
import type { BudgetItem, Category } from '@/types/kira';
import { router, useForm } from '@inertiajs/vue3';
import { LayoutGrid } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';
import AmountInput from '../AmountInput.vue';
import CategoryIcon from '../CategoryIcon.vue';
import { formatRM, monthLabel, parseISO, parseSen, senToInput, shortDate, toISO } from '../format';
import FullScreen from '../FullScreen.vue';

const props = defineProps<{
    categories: Category[];
    budgets: BudgetItem[];
    categorySpendSen: Record<string, number>;
    monthExpenseSen: number;
    currentMonth: string;
    initialCategoryId: number | null;
}>();

const emit = defineEmits<{ close: [] }>();

const quickOptions = [200, 500, 1000, 2000];

const expenseCategories = computed(() => props.categories.filter((c) => c.kind === 'expense'));

const budgetFor = (categoryId: number | null) =>
    props.budgets.find((budget) => budget.category_id === categoryId);

const form = useForm({
    category_id: props.initialCategoryId,
    limit_rm: senToInput(budgetFor(props.initialCategoryId)?.limit_sen ?? null),
});

watch(
    () => form.category_id,
    (categoryId) => {
        form.clearErrors();
        form.limit_rm = senToInput(budgetFor(categoryId)?.limit_sen ?? null);
    },
);

const existing = computed(() => budgetFor(form.category_id));

const spent = computed(() =>
    form.category_id === null
        ? props.monthExpenseSen
        : Number(props.categorySpendSen[form.category_id] ?? 0),
);

const period = computed(() => {
    const first = parseISO(`${props.currentMonth}-01`);
    const last = new Date(first.getFullYear(), first.getMonth() + 1, 0);

    return `${shortDate(toISO(first))} – ${shortDate(toISO(last))}`;
});

const error = computed(() => (form.errors as Record<string, string>).limit_sen ?? form.errors.category_id);

const submit = () => {
    if (form.processing) {
        return;
    }

    form.transform((data) => ({
        category_id: data.category_id,
        limit_sen: parseSen(data.limit_rm),
    })).post('/budgets', { preserveScroll: true, onSuccess: () => emit('close') });
};

const removing = ref(false);

const remove = () => {
    removing.value = true;
    router.delete(`/budgets/${existing.value!.id}`, {
        preserveScroll: true,
        onSuccess: () => emit('close'),
        onFinish: () => (removing.value = false),
    });
};
</script>

<template>
    <FullScreen title="Set Budget" cancel-label="Cancel" @close="emit('close')">
        <template #action>
            <button type="button" class="btn-primary min-h-[36px] px-5" :disabled="form.processing" @click="submit">Save</button>
        </template>

        <form class="space-y-5" novalidate @submit.prevent="submit">
            <AmountInput v-model="form.limit_rm" label="Monthly limit" :error="error" />

            <fieldset>
                <legend class="section-label mb-2">Quick options</legend>
                <div class="grid grid-cols-4 gap-2">
                    <button
                        v-for="option in quickOptions"
                        :key="option"
                        type="button"
                        class="pill justify-center px-2"
                        :class="parseSen(form.limit_rm) === option * 100 ? 'bg-ink text-white' : ''"
                        @click="form.limit_rm = senToInput(option * 100)"
                    >
                        RM {{ option.toLocaleString('en-MY') }}
                    </button>
                </div>
            </fieldset>

            <div class="card flex justify-between gap-3 p-4 text-sm">
                <div>
                    <p class="font-bold">{{ monthLabel(currentMonth) }}</p>
                    <p class="text-xs text-slate-600">{{ period }}</p>
                </div>
                <div class="text-right">
                    <p class="font-bold tabular-nums">{{ formatRM(spent) }}</p>
                    <p class="text-xs text-slate-600">spent so far</p>
                </div>
            </div>

            <fieldset class="min-w-0">
                <legend class="section-label mb-2">Choose category</legend>
                <div class="no-scrollbar -mx-1 flex gap-2 overflow-x-auto px-1 py-1">
                    <button
                        v-for="option in [
                            { id: null, name: 'All spending', icon: null },
                            ...expenseCategories,
                        ]"
                        :key="String(option.id)"
                        type="button"
                        class="flex w-[76px] shrink-0 flex-col items-center gap-1.5 rounded-2xl px-1 py-2.5 text-[11px] font-semibold"
                        :class="form.category_id === option.id ? 'bg-white ring-2 ring-ink' : ''"
                        :aria-pressed="form.category_id === option.id"
                        @click="form.category_id = option.id"
                    >
                        <span
                            v-if="option.id === null"
                            class="squircle h-11 w-11"
                            :class="form.category_id === null ? 'bg-ink text-white' : 'bg-[#F4F4F5]'"
                        >
                            <LayoutGrid class="h-5 w-5" />
                        </span>
                        <CategoryIcon
                            v-else
                            :icon="option.icon"
                            :name="option.name"
                            :active="form.category_id === option.id"
                            size="lg"
                        />
                        <span class="text-center leading-tight">{{ option.name }}</span>
                    </button>
                </div>
            </fieldset>
            <button type="submit" class="sr-only" tabindex="-1">Save</button>
        </form>

        <button v-if="existing" type="button" class="btn-danger w-full" :disabled="removing" @click="remove">
            Remove this budget
        </button>
    </FullScreen>
</template>
