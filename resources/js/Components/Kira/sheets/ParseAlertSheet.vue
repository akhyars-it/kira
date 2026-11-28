<script setup lang="ts">
import type { Account, Category, Institution } from '@/types/kira';
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import AccountPills from '../AccountPills.vue';
import BottomSheet from '../BottomSheet.vue';
import CategoryField from '../CategoryField.vue';

const props = defineProps<{ accounts: Account[]; categories: Category[] }>();

const emit = defineEmits<{ close: [] }>();

const samples: Array<{ label: string; institution: Institution; text: string }> = [
    { label: 'TNG payment', institution: 'tng', text: 'Payment of RM12.50 to ZUS COFFEE was successful' },
    { label: 'MAE DuitNow QR', institution: 'mae', text: 'You have paid RM 18.90 to KEDAI MAKAN via DuitNow QR' },
    { label: 'Money received', institution: 'mae', text: 'You have received RM 150.00 from ALI via DuitNow' },
];

const form = useForm({
    raw_text: '',
    account_id: props.accounts[0]?.id ?? null,
    category_id: null as number | null,
});

// "received" alerts are money in, so offer income categories for them.
const kind = computed(() =>
    /received/i.test(form.raw_text) ? 'income' : 'expense',
);

const filteredCategories = computed(() =>
    props.categories.filter((category) => category.kind === kind.value),
);

watch(
    kind,
    () => (form.category_id = filteredCategories.value[0]?.id ?? null),
    { immediate: true },
);

const useSample = (sample: (typeof samples)[number]) => {
    form.clearErrors();
    form.raw_text = sample.text;
    form.account_id =
        props.accounts.find((a) => a.institution === sample.institution)?.id ??
        form.account_id;
};

const submit = () =>
    form.post('/parse-notification', {
        preserveScroll: true,
        onSuccess: () => emit('close'),
    });
</script>

<template>
    <BottomSheet title="Paste / Parse Alert" @close="emit('close')">
        <form class="space-y-4" novalidate @submit.prevent="submit">
            <label class="block">
                <span class="field-label">Notification text</span>
                <textarea
                    v-model="form.raw_text"
                    rows="4"
                    placeholder="Paste a TNG, MAE or DuitNow alert"
                    class="field text-sm"
                    :aria-invalid="Boolean(form.errors.raw_text)"
                />
                <span v-if="form.errors.raw_text" class="field-error block" role="alert">{{ form.errors.raw_text }}</span>
            </label>

            <div>
                <p class="field-label">Sample formats</p>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="sample in samples"
                        :key="sample.label"
                        type="button"
                        class="rounded-full bg-tile px-3 py-2 text-xs font-semibold"
                        @click="useSample(sample)"
                    >
                        {{ sample.label }}
                    </button>
                </div>
            </div>

            <AccountPills v-model="form.account_id" :accounts="accounts" label="Account" :error="form.errors.account_id" />

            <CategoryField v-model="form.category_id" :categories="filteredCategories" :error="form.errors.category_id" />

            <button type="submit" class="btn-primary w-full" :disabled="form.processing">
                {{ form.processing ? 'Parsing…' : 'Parse & record' }}
            </button>
        </form>
    </BottomSheet>
</template>
