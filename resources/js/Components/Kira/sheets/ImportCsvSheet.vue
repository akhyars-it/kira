<script setup lang="ts">
import type { Account, Category, ImportBatchItem } from '@/types/kira';
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import AccountPills from '../AccountPills.vue';
import BottomSheet from '../BottomSheet.vue';
import CategoryField from '../CategoryField.vue';

const props = defineProps<{
    accounts: Account[];
    categories: Category[];
    importBatches: ImportBatchItem[];
    isNativeAndroid: boolean;
}>();

const emit = defineEmits<{ close: [] }>();

// The Android WebView does not open a file picker, so start with pasting there.
const mode = ref<'file' | 'paste'>(props.isNativeAndroid ? 'paste' : 'file');

const expenseCategories = props.categories.filter((c) => c.kind === 'expense');

const form = useForm({
    file: null as File | null,
    csv_text: '',
    account_id: props.accounts[0]?.id ?? null,
    category_id: expenseCategories[0]?.id ?? props.categories[0]?.id ?? null,
});

const onFile = (event: Event) => {
    form.file = (event.target as HTMLInputElement).files?.[0] ?? null;
};

const submit = () =>
    form
        .transform((data) => ({
            ...data,
            file: mode.value === 'file' ? data.file : null,
            csv_text: mode.value === 'paste' ? data.csv_text : null,
        }))
        .post('/import-csv', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => emit('close'),
        });
</script>

<template>
    <BottomSheet title="Import CSV" @close="emit('close')">
        <form class="space-y-4" novalidate @submit.prevent="submit">
            <p class="text-xs text-slate-600">
                Header row first, then <strong>date, description, debit, credit</strong>.
                Dates as DD/MM/YYYY or YYYY-MM-DD. Rows already imported are skipped.
            </p>

            <div class="grid grid-cols-2 gap-1 rounded-full bg-tile p-1">
                <button
                    v-for="option in (['file', 'paste'] as const)"
                    :key="option"
                    type="button"
                    class="rounded-full py-2 text-xs font-bold"
                    :class="mode === option ? 'bg-ink text-white' : 'text-slate-700'"
                    :aria-pressed="mode === option"
                    @click="mode = option; form.clearErrors()"
                >
                    {{ option === 'file' ? 'Choose file' : 'Paste text' }}
                </button>
            </div>

            <div v-if="mode === 'file'">
                <input
                    type="file"
                    accept=".csv,text/csv"
                    aria-label="CSV file"
                    class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-full file:border-0 file:bg-tile file:px-4 file:py-2.5 file:text-xs file:font-semibold file:text-ink"
                    @change="onFile"
                />
                <p v-if="isNativeAndroid" class="mt-2 text-xs text-slate-600">
                    If no file picker opens, use Paste text.
                </p>
                <p v-if="form.errors.file" class="field-error" role="alert">{{ form.errors.file }}</p>
            </div>

            <label v-else class="block">
                <span class="field-label">CSV text</span>
                <textarea
                    v-model="form.csv_text"
                    rows="5"
                    placeholder="date,description,debit,credit"
                    class="field font-mono text-xs"
                />
                <span v-if="form.errors.csv_text || form.errors.file" class="field-error block" role="alert">
                    {{ form.errors.csv_text || form.errors.file }}
                </span>
            </label>

            <AccountPills v-model="form.account_id" :accounts="accounts" label="Account" :error="form.errors.account_id" />

            <div>
                <p class="section-label mb-2">Category for imported rows</p>
                <CategoryField v-model="form.category_id" :categories="categories" :error="form.errors.category_id" />
            </div>

            <button
                type="submit"
                class="btn-primary w-full"
                :disabled="form.processing || (mode === 'file' ? !form.file : !form.csv_text.trim())"
            >
                {{ form.processing ? 'Importing…' : 'Import' }}
            </button>
        </form>

        <section class="mt-6">
            <h3 class="text-sm font-bold">Recent imports</h3>
            <p v-if="!importBatches.length" class="mt-2 text-xs text-slate-600">No imports yet.</p>
            <ul v-else class="mt-1 divide-y divide-slate-100">
                <li v-for="batch in importBatches" :key="batch.id" class="py-2.5">
                    <p class="truncate text-sm font-semibold">{{ batch.filename }}</p>
                    <p class="text-xs text-slate-600">
                        {{ batch.imported_count }} imported · {{ batch.skipped_duplicates }} duplicates skipped
                    </p>
                </li>
            </ul>
        </section>
    </BottomSheet>
</template>
