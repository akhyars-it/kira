<script setup lang="ts">
import type { Category } from '@/types/kira';
import { ChevronRight } from 'lucide-vue-next';
import { computed, ref } from 'vue';
import CategoryDialog from './CategoryDialog.vue';
import CategoryIcon from './CategoryIcon.vue';

const props = defineProps<{
    categories: Category[];
    anyLabel?: string;
    error?: string;
}>();

const model = defineModel<number | null>({ required: true });

const open = ref(false);

const current = computed(() =>
    props.categories.find((category) => category.id === model.value),
);

const select = (categoryId: number | null) => {
    model.value = categoryId;
    open.value = false;
};
</script>

<template>
    <div>
        <button
            type="button"
            class="flex w-full items-center gap-3 rounded-2xl bg-white p-3 text-left shadow-card"
            @click="open = true"
        >
            <span class="squircle h-9 w-9">
                <CategoryIcon :icon="current?.icon" class="h-4 w-4" />
            </span>
            <span class="flex-1 truncate text-sm font-semibold">
                Category · {{ current?.name ?? anyLabel ?? 'Choose' }}
            </span>
            <ChevronRight class="h-4 w-4 text-slate-600" />
        </button>
        <p v-if="error" class="field-error">{{ error }}</p>
        <CategoryDialog
            v-if="open"
            :categories="categories"
            :selected="model"
            :any-label="anyLabel"
            @select="select"
            @close="open = false"
        />
    </div>
</template>
