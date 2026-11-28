<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import AmountInput from '../AmountInput.vue';
import { goalIcons } from '../catalog';
import { optionalSen, parseSen } from '../format';
import FullScreen from '../FullScreen.vue';

const emit = defineEmits<{ close: [] }>();

const form = useForm({
    title: '',
    icon: 'flag',
    target_rm: '',
    saved_rm: '',
    monthly_rm: '',
    deadline: '',
});

const errors = computed(() => form.errors as Record<string, string>);

const submit = () => {
    if (form.processing) {
        return;
    }

    form.transform((data) => ({
        title: data.title,
        icon: data.icon,
        target_sen: parseSen(data.target_rm),
        saved_sen: optionalSen(data.saved_rm),
        monthly_target_sen: optionalSen(data.monthly_rm),
        deadline: data.deadline || null,
    })).post('/goals', { preserveScroll: true, onSuccess: () => emit('close') });
};
</script>

<template>
    <FullScreen title="New Savings Goal" cancel-label="Cancel" @close="emit('close')">
        <template #action>
            <button type="button" class="btn-primary min-h-[36px] px-5" :disabled="form.processing" @click="submit">Save</button>
        </template>

        <form class="space-y-5" novalidate @submit.prevent="submit">
            <AmountInput v-model="form.target_rm" label="Target" :error="errors.target_sen" />

            <label class="block">
                <span class="section-label">Goal name</span>
                <input v-model="form.title" type="text" maxlength="255" class="field mt-2 bg-white shadow-card" />
                <span v-if="errors.title" class="field-error block">{{ errors.title }}</span>
            </label>

            <fieldset>
                <legend class="section-label mb-2">Icon</legend>
                <div class="grid grid-cols-6 gap-2">
                    <button
                        v-for="(icon, key) in goalIcons"
                        :key="key"
                        type="button"
                        class="flex aspect-square items-center justify-center rounded-2xl shadow-card"
                        :class="form.icon === key ? 'bg-ink text-white' : 'bg-white'"
                        :aria-label="String(key)"
                        :aria-pressed="form.icon === key"
                        @click="form.icon = String(key)"
                    >
                        <component :is="icon" class="h-5 w-5" />
                    </button>
                </div>
            </fieldset>

            <div class="grid grid-cols-2 gap-3">
                <label class="block">
                    <span class="section-label">Saved already (RM)</span>
                    <input v-model="form.saved_rm" type="text" inputmode="decimal" placeholder="0.00" class="field mt-2 bg-white tabular-nums shadow-card" />
                    <span v-if="errors.saved_sen" class="field-error block">{{ errors.saved_sen }}</span>
                </label>
                <label class="block">
                    <span class="section-label">Monthly (RM)</span>
                    <input v-model="form.monthly_rm" type="text" inputmode="decimal" placeholder="Optional" class="field mt-2 bg-white tabular-nums shadow-card" />
                    <span v-if="errors.monthly_target_sen" class="field-error block">{{ errors.monthly_target_sen }}</span>
                </label>
            </div>

            <label class="block">
                <span class="section-label">Deadline (optional)</span>
                <input v-model="form.deadline" type="date" class="field mt-2 bg-white shadow-card" />
                <span v-if="errors.deadline" class="field-error block">{{ errors.deadline }}</span>
            </label>
            <button type="submit" class="sr-only" tabindex="-1">Save</button>
        </form>
    </FullScreen>
</template>
