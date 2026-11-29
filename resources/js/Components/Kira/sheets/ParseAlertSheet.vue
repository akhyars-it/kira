<script setup lang="ts">
import type { Account, Category, Institution } from '@/types/kira';
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import AccountPills from '../AccountPills.vue';
import BottomSheet from '../BottomSheet.vue';
import CategoryField from '../CategoryField.vue';

const props = defineProps<{
    accounts: Account[];
    categories: Category[];
    /** A captured alert that could not be recorded on its own. */
    prefill?: { raw_text: string; package: string | null };
}>();

const emit = defineEmits<{ close: [] }>();

const samples: Array<{ label: string; institution: Institution; text: string }> = [
    { label: 'TNG payment', institution: 'tng', text: 'Payment of RM12.50 to ZUS COFFEE was successful' },
    { label: 'MAE DuitNow QR', institution: 'mae', text: 'You have paid RM 18.90 to KEDAI MAKAN via DuitNow QR' },
    { label: 'Money received', institution: 'mae', text: 'You have received RM 150.00 from ALI via DuitNow' },
    { label: 'Bank Islam QR', institution: 'bank_islam', text: 'Your QR transfer of RM1.00 to KEDAI MAKAN is successful.' },
];

/** Wording or an app name that gives away which account an alert belongs to. */
const hints: Array<[RegExp, Institution[]]> = [
    [/gx\s?bank/i, ['gxbank']],
    [/tngdigital|\bTNG\b|touch\s?.?n.?\s?go/i, ['tng']],
    [/pbebank|public\s?bank/i, ['public_bank']],
    [/\brhb/i, ['rhb']],
    [/hong\s?leong|\bhlb\b/i, ['hlb']],
    [/cimb/i, ['cimb']],
    [/\b(my)?boost\b/i, ['boost']],
    [/grab(pay|taxi)/i, ['grabpay']],
    [/maybank|\bmae\b|\bm2u\b/i, ['mae', 'maybank']],
    [/bank\s?islam|\bbimb\b|your (qr|duitnow|instant|fund) transfer/i, ['bank_islam']],
];

const accountFor = (source: string) => {
    const wanted = hints.find(([pattern]) => pattern.test(source))?.[1] ?? [];

    return props.accounts.find((a) => a.institution !== null && wanted.includes(a.institution))?.id;
};

const form = useForm({
    raw_text: props.prefill?.raw_text ?? '',
    account_id:
        accountFor(props.prefill?.package ?? '') ??
        accountFor(props.prefill?.raw_text ?? '') ??
        props.accounts[0]?.id ??
        null,
    // Left empty, the merchant's usual category is used.
    category_id: null as number | null,
    package: props.prefill?.package ?? null,
});

// "received" alerts are money in, so offer income categories for them.
const kind = computed(() =>
    /received|to you\b/i.test(form.raw_text) ? 'income' : 'expense',
);

const filteredCategories = computed(() =>
    props.categories.filter((category) => category.kind === kind.value),
);

watch(kind, () => (form.category_id = null));

// Follow the pasted text until the app that sent it is already known.
watch(
    () => form.raw_text,
    (text) => {
        if (!form.package) {
            form.account_id = accountFor(text) ?? form.account_id;
        }
    },
);

const useSample = (sample: (typeof samples)[number]) => {
    form.clearErrors();
    form.package = null;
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
                    placeholder="Paste a bank or e-wallet alert"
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

            <CategoryField v-model="form.category_id" :categories="filteredCategories" any-label="Auto" :error="form.errors.category_id" />

            <button type="submit" class="btn-primary w-full" :disabled="form.processing">
                {{ form.processing ? 'Parsing…' : 'Parse & record' }}
            </button>
        </form>
    </BottomSheet>
</template>
