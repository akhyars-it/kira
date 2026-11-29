<script setup lang="ts">
import { Calculator } from 'lucide-vue-next';
import { onMounted, ref } from 'vue';
import { evaluate, OPERATORS, type Operator } from './calculator';

const props = defineProps<{
    /** Puts the cursor in the field as soon as it appears. */
    focusOnOpen?: boolean;
    label?: string;
    error?: string;
    /** Offers a keypad strip for adding up split items. */
    calculator?: boolean;
}>();

const model = defineModel<string>({ required: true });

const input = ref<HTMLInputElement | null>(null);
const open = ref(false);
const problem = ref('');

onMounted(() => {
    if (props.focusOnOpen) {
        input.value?.focus({ preventScroll: true });
    }
});

const append = (operator: Operator) => {
    problem.value = '';

    if (model.value.trim() !== '') {
        // Choosing another operator replaces the one still waiting for a number.
        model.value = model.value.replace(/[+−×÷*/-]$/, '') + operator;
    }

    input.value?.focus();
};

const equals = () => {
    const result = evaluate(model.value);
    problem.value = result === null ? 'That sum cannot be worked out.' : '';

    if (result !== null) {
        model.value = result;
    }
};
</script>

<template>
    <div class="py-2 text-center">
        <span class="section-label">{{ label ?? 'AMOUNT' }}</span>
        <div class="mt-1 flex items-center justify-center gap-2">
            <label class="flex min-w-0 items-baseline justify-center gap-2">
                <span class="text-2xl font-bold text-slate-600">RM</span>
                <input
                    ref="input"
                    v-model="model"
                    type="text"
                    inputmode="decimal"
                    placeholder="0.00"
                    autocomplete="off"
                    :aria-label="label ?? 'Amount'"
                    :size="Math.max(4, model.length)"
                    class="min-w-0 max-w-[75%] border-0 bg-transparent p-0 text-5xl font-extrabold tabular-nums tracking-tight placeholder:text-slate-600/60 focus:ring-0"
                    @input="problem = ''"
                    @keydown.enter="open && (equals(), $event.preventDefault())"
                />
            </label>
            <button
                v-if="calculator"
                type="button"
                class="icon-btn"
                :class="open ? 'icon-btn-active' : ''"
                aria-label="Calculator"
                :aria-expanded="open"
                @click="open = !open"
            >
                <Calculator class="h-[18px] w-[18px]" :stroke-width="1.75" />
            </button>
        </div>
        <div v-if="calculator && open" class="mx-auto mt-3 grid max-w-xs grid-cols-5 gap-2" role="group" aria-label="Calculator keys">
            <!-- Keeping focus on the field stops the keyboard from closing between keys. -->
            <button
                v-for="operator in OPERATORS"
                :key="operator"
                type="button"
                class="rounded-xl bg-white py-2.5 text-lg font-bold shadow-card"
                @pointerdown.prevent
                @click="append(operator)"
            >
                {{ operator }}
            </button>
            <button type="button" class="rounded-xl bg-[#09090B] py-2.5 text-lg font-bold text-white" aria-label="Equals" @pointerdown.prevent @click="equals">
                =
            </button>
        </div>
        <span v-if="problem || error" class="field-error block" role="alert">{{ problem || error }}</span>
    </div>
</template>
